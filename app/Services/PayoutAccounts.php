<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\PlatformAdmin;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Notifications\PayoutAccountDecision;
use App\Notifications\PlatformEvent;
use App\Support\Iban;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * حساب التسوية للمدفوعات الإلكترونية (TAS-2953). المنشأة تحدده (الآيبان واسم صاحبه وشهادته) فيصير بانتظار مراجعة المنصة،
 * والمنصة تعتمده أو ترفضه بسبب. أي تغيير في الآيبان أو صاحبه أو الشهادة يعيده إلى المراجعة.
 * يُربط بحساب بنكي في دفاتر المنشأة (بالآيبان نفسه، أو يُنشأ) لتُسجَّل عليه سندات التسوية.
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
        if ($current && $current->iban === $iban && $current->holder === $holder && ! $certificate) {
            return $current;
        }
        if (! $certificate && ! $current?->certificate_path) {
            throw ValidationException::withMessages(['certificate' => __('أرفق شهادة الآيبان من البنك.')]);
        }

        $account = DB::transaction(function () use ($est, $user, $iban, $holder, $certificate, $current) {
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
            ];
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

        $admins = PlatformAdmin::query()->where('is_active', true)->get();
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'مراجعة حساب تسوية', [
            'الآيبان: '.$account->ibanFormatted().($account->bank_name ? ' ('.$account->bank_name.')' : '').'.',
            'صاحب الحساب: '.$account->holder.'.',
            'راجع شهادة الآيبان ثم اعتمد الحساب أو ارفضه من «مدفوعات المتاجر» ← «حسابات التسوية».',
        ])));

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
        $status = $action === 'approve' ? 'approved' : 'rejected';
        if ($account->status === $status) {
            throw ValidationException::withMessages(['action' => __('الحساب في هذه الحالة من قبل.')]);
        }
        $account->update(['status' => $status, 'reason' => $status === 'rejected' ? Str::limit(trim($reason), 300, '') : null, 'reviewed_by' => $adminId, 'reviewed_at' => now()]);

        $owners = User::query()->where('establishment_id', $account->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PayoutAccountDecision($account)));

        return $account;
    }
}
