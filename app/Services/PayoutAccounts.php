<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Notifications\PayoutAccountDecision;
use App\Notifications\PlatformEvent;
use App\Payments\IbanVerification;
use App\Payments\LfeenPayments\Merchants;
use App\Platform\AdminAccess;
use App\Support\Iban;
use App\Support\SaudiId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * حساب التسوية للمدفوعات الإلكترونية (TAS-2953). المنشأة تحدده (الآيبان واسم صاحبه وشهادته) فيصير بانتظار مراجعة المنصة،
 * والمنصة تعتمده أو ترفضه بسبب. أي تغيير في الآيبان أو صاحبه أو الشهادة يعيده إلى المراجعة.
 * يُربط بحساب بنكي في دفاتر المنشأة (بالآيبان نفسه، أو يُنشأ) لتُسجَّل عليه سندات التسوية.
 * التحقق الآلي (TAS-2960): إن كان مفعّلًا يُسأل البنك عبر vIBAN أن الآيبان يخص رقم المنشأة قبل الإرسال؛ الرفض يوقف الإرسال،
 * وتعذّر الخدمة يرسله «لم يُتحقق آليًا» ليعيد المراجع التحقق. النتيجة واسم صاحب الحساب لدى البنك تُحفظ مع الحساب.
 * تأكيد البنك أن الآيبان يخص المنشأة (والاسم لديه لا يخالفها) يعتمد الحساب آليًا بلا انتظار (TAS-3500)، وللمنصة رفضه بعدها بسبب.
 */
class PayoutAccounts
{
    public static function for(int $estId): ?StorePayoutAccount
    {
        return StorePayoutAccount::where('establishment_id', $estId)->first();
    }

    /** @throws ValidationException */
    public function submit(Establishment $est, User $user, string $iban, string $holder, ?UploadedFile $certificate): StorePayoutAccount
    {
        $iban = Iban::normalize($iban);
        $holder = trim(preg_replace('/\s+/u', ' ', $holder));
        if (! Iban::valid($iban)) {
            throw ValidationException::withMessages(['iban' => __('الآيبان غير صحيح: يبدأ بـ SA ويليه 22 رقمًا، وتحقّق من الأرقام.')]);
        }
        $current = self::for($est->id);
        $unchanged = $current && $current->iban === $iban && $current->holder === $holder && ! $certificate;
        // هوية من يضيف حساب التسوية (TAS-3220): حين يعمل نفاذ أو أبشر لا يُرسل حساب جديد قبل التحقق من هوية المالك أو المفوض في طلب التوثيق،
        // فنعرف أن صاحب الرقم الذي يطابقه البنك (أو المفوض عن المنشأة) هو من يدير المتجر
        if (! $unchanged && LegalVerification::identityRequired() && ! LegalVerification::identityMethod($est)) {
            throw ValidationException::withMessages(['iban' => __('تحقق أولًا من هوية المالك أو المفوض في «توثيق المنشأة» (نفاذ أو رمز أبشر)، ثم أضف حساب التسوية.')]);
        }
        if (! $unchanged && ! $certificate && ! $current?->certificate_path) {
            throw ValidationException::withMessages(['certificate' => __('أرفق شهادة الآيبان من البنك.')]);
        }

        $verify = $this->verification($est, $iban, $holder, $current);
        if ($unchanged) {
            // لا تغيير في البيانات: تُحدَّث نتيجة التحقق فقط إن أُعيد (كانت الخدمة متعذّرة)
            $verify && $current->update($verify);

            return $this->autoApprove($current);
        }

        $account = DB::transaction(function () use ($est, $user, $iban, $holder, $certificate, $current, $verify) {
            $bankName = Iban::bank($iban);
            $fa = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->get()
                ->first(fn ($a) => Iban::normalize($a->iban) === $iban);
            if ($fa) {
                $fa->is_active || $fa->update(['is_active' => true]);
            } else {
                $fa = FinancialAccount::create([
                    'establishment_id' => $est->id, 'type' => 'bank', 'name' => Str::limit(($bankName ?? __('حساب بنكي')).' — '.__('حساب التسوية'), 100, ''),
                    'bank_name' => $bankName, 'iban' => $iban, 'is_active' => true, 'all_branches' => true,
                ]);
            }
            $data = [
                'financial_account_id' => $fa->id, 'iban' => $iban, 'bank_name' => $bankName, 'holder' => $holder,
                'status' => 'pending', 'reason' => null, 'submitted_by' => $user->id, 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null,
            ] + ($verify ?? self::clearVerification($current, $iban));
            if ($certificate) {
                $data['certificate_path'] = $certificate->store('payout-accounts/'.$est->id, 'local');
                $data['certificate_name'] = Str::limit($certificate->getClientOriginalName(), 180, '');
            }
            $old = $current?->certificate_path;
            $account = StorePayoutAccount::updateOrCreate(['establishment_id' => $est->id], $data);
            if ($certificate && $old && $old !== $account->certificate_path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }

            return $account;
        });
        $this->autoApprove($account);

        $admins = AdminAccess::recipients('store_payments'); // القسم المعني (TAS-3177)
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'مراجعة حساب تسوية', [
            'الآيبان: '.$account->ibanFormatted().($account->bank_name ? ' ('.$account->bank_name.')' : '').'.',
            'صاحب الحساب: '.$account->holder.'.',
            'هوية المالك أو المفوض: '.match (LegalVerification::identityMethod($est)) {
                'nafath' => 'متحقق عبر نفاذ'.($est->legal_nafath_name ? ' ('.$est->legal_nafath_name.')' : ''),
                'absher' => 'متحقق برمز أبشر',
                default => 'لم يُتحقق منها',
            }.'.',
            'التحقق من البنك: '.$account->verifyLabel(false).($account->verify_name ? ' — الاسم لدى البنك: '.$account->verify_name : '').'.',
            $account->isApproved() ? 'اعتُمد آليًا بتأكيد البنك. راجعه من «مدفوعات المتاجر» ← «حسابات التسوية»، وارفضه بسبب إن لزم.'
                : 'راجع شهادة الآيبان ثم اعتمد الحساب أو ارفضه من «مدفوعات المتاجر» ← «حسابات التسوية».',
        ])));

        return $account;
    }

    /** حساب بانتظار المراجعة أكّد البنك أنه للمنشأة، والاسم لديه لا يخالفها: يُعتمد آليًا وتُسجَّل المنشأة لدى بوابة لفين أو تُزامَن */
    private function autoApprove(StorePayoutAccount $account): StorePayoutAccount
    {
        if ($account->status === 'pending' && $account->verify_status === IbanVerification::VERIFIED && $account->bankNameMatches() !== false) {
            $account->update(['status' => 'approved', 'reason' => null, 'reviewed_by' => null, 'reviewed_at' => now()]);
            app(Merchants::class)->enrollQuietly($account->establishment);
        }

        return $account;
    }

    /**
     * قرار المنصة: approve | reject (الرفض يحتاج سببًا يراه التاجر)
     *
     * @throws ValidationException
     */
    public function decide(StorePayoutAccount $account, string $action, ?string $reason, ?int $adminId): StorePayoutAccount
    {
        if ($action === 'reject' && blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('اكتب سبب الرفض ليعرفه التاجر.')]);
        }
        if ($action === 'approve' && $account->verify_status === IbanVerification::MISMATCH) {
            throw ValidationException::withMessages(['action' => __('لم يؤكد البنك أن الآيبان يخص المنشأة، فلا يُعتمد. ارفضه بسبب، أو أعد التحقق بعد تصحيح بيانات التوثيق.')]);
        }
        $status = $action === 'approve' ? 'approved' : 'rejected';
        if ($account->status === $status) {
            throw ValidationException::withMessages(['action' => __('الحساب في هذه الحالة من قبل.')]);
        }
        $account->update(['status' => $status, 'reason' => $status === 'rejected' ? Str::limit(trim($reason), 300, '') : null, 'reviewed_by' => $adminId, 'reviewed_at' => now()]);
        // اعتمادنا يكفي (TAS-3546): تُسجَّل المنشأة لدى بوابة لفين تلقائيًا إن اكتملت بياناتها، أو يصلها الآيبان الجديد إن كانت مسجلة
        $status === 'approved' && app(Merchants::class)->enrollQuietly($account->establishment);

        $owners = User::query()->where('establishment_id', $account->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PayoutAccountDecision($account)));

        return $account;
    }

    /**
     * رقم المالك الذي يُتحقق به من الآيبان: الرقم الموحد للمنشأة (10 أرقام)، أو هوية صاحب وثيقة العمل الحر.
     * المنشأة التي لم تكتب رقمها الموحد بعد يُستعمل لها رقم هوية المالك أو المفوض من طلب التوثيق.
     */
    public static function identity(Establishment $est): ?string
    {
        $cr = SaudiId::normalize((string) $est->cr_number);
        $id = SaudiId::normalize((string) $est->legal_id_number);
        if ($est->legal_type !== 'freelance' && preg_match('/^\d{10}$/', $cr)) {
            return $cr;
        }

        return SaudiId::valid($id) ? $id : null;
    }

    /**
     * يتحقق من الآيبان عند البنك إن لزم: null = لا حاجة (الخدمة غير مفعّلة، أو تحقق سابق ناجح للآيبان والرقم نفسيهما)،
     * وإلا أعمدة النتيجة للحفظ. الرفض يرمي خطأ التحقق فلا يُرسل الحساب.
     *
     * @throws ValidationException
     */
    private function verification(Establishment $est, string $iban, string $holder, ?StorePayoutAccount $current): ?array
    {
        if (! IbanVerification::enabled()) {
            return null;
        }
        $identity = self::identity($est);
        if (! $identity) {
            throw ValidationException::withMessages(['iban' => __('أكمل طلب التوثيق أولًا: نتحقق من البنك أن الآيبان يخص المنشأة برقمها الموحد، أو برقم هوية صاحب وثيقة العمل الحر.')]);
        }
        if ($current && $current->iban === $iban && $current->verify_identity === $identity && $current->verify_status === IbanVerification::VERIFIED) {
            return null;
        }
        $key = 'iban-verify:'.$est->id;
        $max = max(1, (int) config('iban.attempts_per_hour', 5));
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['iban' => __('تجاوزت عدد محاولات التحقق من الآيبان. حاول بعد :min دقيقة.', ['min' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        RateLimiter::hit($key, 3600);

        $r = app(IbanVerification::class)->verify($iban, $identity, $holder);
        if ($r['status'] === IbanVerification::MISMATCH) {
            throw ValidationException::withMessages(['iban' => __('لم يؤكد البنك أن هذا الآيبان يخص المنشأة صاحبة الرقم :id. تأكد من الأرقام، ومن أنه حساب المنشأة نفسها لا حساب شخصي آخر.', ['id' => $identity])]);
        }

        return self::verifyColumns($r, $identity);
    }

    /** المراجع يعيد التحقق من البنك (بلا حد المحاولات): يحفظ النتيجة بما فيها الرفض، ولا يغيّر حالة المراجعة */
    public function reverify(StorePayoutAccount $account): StorePayoutAccount
    {
        $est = $account->establishment;
        $identity = self::identity($est);
        if (! IbanVerification::enabled()) {
            throw ValidationException::withMessages(['verify' => __('التحقق الآلي من الآيبان غير مفعّل. فعّله من «الإعداد».')]);
        }
        if (! $identity) {
            throw ValidationException::withMessages(['verify' => __('لا يوجد للمنشأة رقم موحد أو رقم هوية صحيح في طلب التوثيق.')]);
        }
        $account->update(self::verifyColumns(app(IbanVerification::class)->verify($account->iban, $identity, $account->holder), $identity));

        return $account;
    }

    private static function verifyColumns(array $r, string $identity): array
    {
        return [
            'verify_status' => $r['status'], 'verify_name' => $r['name'] ? Str::limit($r['name'], 150, '') : null,
            'verify_bank' => $r['bank'] ? Str::limit($r['bank'], 100, '') : null, 'verify_identity' => $identity,
            'verify_note' => $r['note'] ? Str::limit($r['note'], 200, '') : null, 'verified_at' => now(),
        ];
    }

    /** آيبان جديد والخدمة غير مفعّلة: لا تبقى نتيجة تحقق قديمة لآيبان آخر */
    private static function clearVerification(?StorePayoutAccount $current, string $iban): array
    {
        return $current && $current->iban === $iban ? [] : array_fill_keys(['verify_status', 'verify_name', 'verify_bank', 'verify_identity', 'verify_note', 'verified_at'], null);
    }
}
