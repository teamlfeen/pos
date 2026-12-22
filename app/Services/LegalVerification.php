<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\User;
use App\Notifications\LegalDecision;
use App\Notifications\PlatformEvent;
use App\Payments\LfeenPayments\Merchants;
use App\Platform\AdminAccess;
use App\Support\Hijri;
use App\Support\Nationalities;
use App\Support\SaudiId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * توثيق المنشأة (TAS-2787): التاجر يكتب نوع الكيان وأرقامه ورابط منصة الأعمال، فتصير «قيد المراجعة» ويُبلَّغ مشرفو المنصة.
 * الأدمن يعتمد ما صحّ منها (لقطة legal_approved) أو يرفض بسبب، والمتجر يعرض شارات اللقطة المعتمدة فقط.
 * طلب التوثيق (TAS-2958) لا يُرسل إلا بالوثيقة الأساسية (رقم السجل التجاري بعشر خانات وملفه، أو وثيقة العمل الحر وملفها)
 * وهوية المالك أو المفوض (رقم صحيح بخانة الفحص والاسم كما في الهوية)، والملفات في التخزين الخاص.
 */
class LegalVerification
{
    /** الحقول التي يغيّر تعديلها حالة التوثيق */
    public const FIELDS = ['legal_type', 'cr_number', 'vat_number', 'freelance_number', 'sbc_url'];

    /** حقول الطلب التي يعيد تغييرها الطلب إلى المراجعة */
    public const REQUEST_FIELDS = ['legal_type', 'cr_number', 'freelance_number', 'sbc_url', 'legal_doc_path', 'legal_id_number', 'legal_id_name', 'legal_id_role',
        'legal_birth_date', 'legal_birth_hijri', 'legal_id_expiry', 'legal_id_expiry_hijri', 'legal_nationality', 'legal_id_image_path'];

    /** بيانات صاحب الهوية في العمل الحر (TAS-3052): تُطلب مع الوثيقة لأن الكيان فرد */
    public const OWNER_FIELDS = ['legal_birth_date', 'legal_birth_hijri', 'legal_id_expiry', 'legal_id_expiry_hijri', 'legal_nationality'];

    public const ID_ROLES = ['owner' => 'المالك', 'delegate' => 'مفوض عن المنشأة'];

    /** طريقة التحقق من هوية صاحب الرقم (TAS-3220): nafath، أو absher (رمز إلى جواله المسجّل في أبشر)، أو null */
    public static function identityMethod(Establishment $est, ?string $idNumber = null): ?string
    {
        $id = $idNumber ?? $est->legal_id_number;

        return match (true) {
            Nafath::verifiedFor($est, $id) => 'nafath',
            Absher::verifiedFor($est, $id) => 'absher',
            default => null,
        };
    }

    /** التحقق من الهوية مطلوب: إحدى الطريقتين مفعّلة في لوحة المنصة */
    public static function identityRequired(): bool
    {
        return Nafath::enabled() || Absher::enabled();
    }

    /** ما ينقص الطلب ليُرسل أو يُعتمد: [مفتاح => تسمية] */
    public static function missing(Establishment $est): array
    {
        $free = $est->legal_type === 'freelance';
        $out = [];
        if ($free ? ! preg_match('/^FL-\d{6,12}$/', (string) $est->freelance_number) : ! preg_match('/^\d{10}$/', (string) $est->cr_number)) {
            $out['number'] = $free ? __('رقم وثيقة العمل الحر') : __('الرقم الموحد للمنشأة (10 أرقام)');
        }
        if (! $est->legal_doc_path || $est->legal_doc_type !== ($est->legal_type ?: 'company')) {
            $out['document'] = $free ? __('ملف وثيقة العمل الحر') : __('ملف السجل التجاري');
        }
        if (! Nafath::validId($est->legal_id_number)) {
            $out['id_number'] = __('رقم هوية المالك أو المفوض');
        }
        if (mb_strlen(trim((string) $est->legal_id_name)) < 3) {
            $out['id_name'] = __('الاسم كما في الهوية');
        }
        if ($free) {
            if (! $est->legal_birth_date) {
                $out['birth'] = __('تاريخ ميلاد المالك');
            }
            if (! $est->legal_id_expiry || $est->legal_id_expiry->lt(today())) {
                $out['id_expiry'] = __('تاريخ انتهاء الهوية (سارية)');
            }
            if (! $est->legal_nationality) {
                $out['nationality'] = __('الجنسية');
            }
            if (! $est->legal_id_image_path && ! Nafath::verifiedFor($est, $est->legal_id_number)) {
                $out['id_image'] = __('صورة الهوية');
            }
        }

        return $out;
    }

    public static function complete(Establishment $est): bool
    {
        return self::missing($est) === [];
    }

    /** الاسم في الهوية يطابق اسم مالك الحساب (بلا فرق في المسافات وحالة الأحرف) — للمراجع */
    public static function idNameMatches(Establishment $est, ?string $name): bool
    {
        $norm = fn (?string $s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));

        return filled($name) && $norm($name) === $norm($est->legal_id_name);
    }

    /**
     * التاجر يرسل طلب التوثيق أو يحدّثه. $data: legal_type وcr_number أو freelance_number، وsbc_url، وid_number وid_name وid_role.
     * لا تغيير → يعيد false. أي تغيير في الأرقام أو الملف أو الهوية يعيد الطلب «قيد المراجعة» ويُبلغ المنصة.
     *
     * @throws ValidationException
     */
    public function request(Establishment $est, array $data, ?UploadedFile $document, ?UploadedFile $idImage = null): bool
    {
        $free = $data['legal_type'] === 'freelance';
        // نفاذ (TAS-2961): لا يُرسل الطلب إلا بعد نجاح نفاذ لرقم الهوية نفسه، والاسم الرسمي منه لا من الإدخال
        if (Nafath::enabled()) {
            if (! Nafath::verifiedFor($est, $data['id_number'] ?? null)) {
                throw ValidationException::withMessages(['id_number' => __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.')]);
            }
            $data['id_name'] = $est->legal_nafath_name ?: ($data['id_name'] ?? '');
        } elseif (Absher::enabled() && ! Absher::verifiedFor($est, $data['id_number'] ?? null)) {
            // بلا نفاذ: رمز أبشر إلى جوال صاحب الهوية المسجّل (TAS-3220)، والاسم يُكتب وتطابقه المنصة مع الوثيقة
            throw ValidationException::withMessages(['id_number' => __('تحقق من الهوية برمز أبشر قبل إرسال الطلب.')]);
        }
        $values = [
            'legal_type' => $data['legal_type'],
            'cr_number' => $free ? $est->cr_number : SaudiId::normalize($data['cr_number'] ?? ''),
            'freelance_number' => $free ? self::freelanceNumber($data['freelance_number'] ?? null) : null,
            'sbc_url' => filled($data['sbc_url'] ?? null) ? trim($data['sbc_url']) : null,
            'legal_id_number' => SaudiId::normalize($data['id_number'] ?? ''),
            'legal_id_name' => trim(preg_replace('/\s+/u', ' ', (string) ($data['id_name'] ?? ''))),
            'legal_id_role' => $data['id_role'] ?? 'owner',
            // نشاط السجل التجاري (رمز ISIC أو وصفه): تقترح منه المنصة فئات النشاط المسموحة (TAS-2972)
            'legal_activity' => filled($data['activity'] ?? null) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $data['activity'])), 0, 200) : null,
        ];
        if ($free) {
            // بيانات صاحب الهوية (TAS-3052): ما أعاده نفاذ للهوية نفسها يغلب ما كُتب
            $nf = Nafath::verifiedFor($est, $values['legal_id_number']) ? (array) $est->legal_nafath_data : [];
            $values += [
                'legal_birth_date' => $nf['birth'] ?? ($data['birth_date'] ?? null),
                'legal_birth_hijri' => isset($nf['birth']) ? ($nf['birth_hijri'] ?? null) : ($data['birth_hijri'] ?? null),
                'legal_id_expiry' => $nf['expiry'] ?? ($data['id_expiry'] ?? null),
                'legal_id_expiry_hijri' => isset($nf['expiry']) ? ($nf['expiry_hijri'] ?? null) : ($data['id_expiry_hijri'] ?? null),
                'legal_nationality' => Nationalities::fromId($values['legal_id_number']) ?? $nf['nationality'] ?? ($data['nationality'] ?? null),
            ];
            if (! $idImage && ! $est->legal_id_image_path && ! Nafath::verifiedFor($est, $values['legal_id_number'])) {
                throw ValidationException::withMessages(['id_image' => __('أرفق صورة الهوية، أو تحقق منها عبر نفاذ.')]);
            }
        }
        if (! $document && ($est->legal_doc_type !== $data['legal_type'] || ! $est->legal_doc_path)) {
            throw ValidationException::withMessages(['document' => $free ? __('أرفق ملف وثيقة العمل الحر.') : __('أرفق ملف السجل التجاري.')]);
        }
        $raw = fn ($k) => ($c = $est->{$k}) instanceof \DateTimeInterface ? $c->format('Y-m-d') : (string) ($c ?? '');
        $changed = $document || $idImage || collect($values)->contains(fn ($v, $k) => (string) $v !== $raw($k));
        if (! $changed && $est->legal_status !== 'none') {
            return false;
        }

        $old = $est->legal_doc_path;
        $oldImage = $est->legal_id_image_path;
        DB::transaction(function () use ($est, $values, $document, $old, $idImage, $oldImage) {
            if ($idImage) {
                $values['legal_id_image_path'] = $idImage->store('legal/'.$est->id, 'local');
                $values['legal_id_image_name'] = Str::limit($idImage->getClientOriginalName(), 180, '');
                $oldImage && DB::afterCommit(fn () => Storage::disk('local')->delete($oldImage));
            }
            if ($document) {
                $values['legal_doc_path'] = $document->store('legal/'.$est->id, 'local');
                $values['legal_doc_name'] = Str::limit($document->getClientOriginalName(), 180, '');
                $values['legal_doc_type'] = $values['legal_type'];
                $old && DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }
            $est->forceFill($values);
            // المعتمد مسبقًا يبقى معروضًا ما دام مطابقًا؛ الشارة التي تغيّرت قيمتها تختفي حتى تُعتمد من جديد
            $approved = array_intersect_assoc((array) $est->legal_approved, self::claims($est));
            $est->forceFill([
                'legal_approved' => $approved ?: null, 'legal_status' => 'pending', 'legal_note' => null, 'legal_submitted_at' => now(),
            ])->save();
        });
        $this->notifyPlatform($est);

        return true;
    }

    private function notifyPlatform(Establishment $est): void
    {
        $admins = AdminAccess::recipients('stores'); // القسم المعني (TAS-3177)
        $free = $est->legal_type === 'freelance';
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'طلب توثيق منشأة', [
            'نوع الكيان: '.(Establishment::LEGAL_TYPES[$est->legal_type] ?? $est->legal_type).'.',
            ($free ? 'وثيقة العمل الحر: '.$est->freelance_number : 'الرقم الموحد: '.$est->cr_number).'.',
            'هوية '.(self::ID_ROLES[$est->legal_id_role] ?? 'المالك').': '.$est->legal_id_number.' ('.$est->legal_id_name.').',
            ...($free ? ['صاحب الهوية: مولود '.self::date($est, 'birth').'، والهوية تنتهي '.self::date($est, 'expiry').'، الجنسية: '.(Nationalities::ALL[$est->legal_nationality][0] ?? '—').($est->legal_id_image_path ? '، ومعها صورة الهوية.' : '.')] : []),
            match (self::identityMethod($est)) {
                'nafath' => 'متحقق عبر نفاذ: '.$est->legal_nafath_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').'.',
                'absher' => 'متحقق برمز أبشر: '.$est->legal_absher_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').'.',
                default => 'لم يُتحقق من الهوية عبر نفاذ ولا أبشر.',
            },
            'راجع الوثيقة والهوية ومطابقة الاسم ثم اعتمد الشارات الصحيحة من صفحة المتجر.',
        ])));
    }

    /** تاريخ الميلاد أو انتهاء الهوية للعرض: الهجري كما كُتب ومعه الميلادي، أو الميلادي وحده */
    public static function date(Establishment $est, string $which): string
    {
        [$g, $h] = $which === 'birth' ? [$est->legal_birth_date, $est->legal_birth_hijri] : [$est->legal_id_expiry, $est->legal_id_expiry_hijri];
        if (! $g) {
            return '—';
        }

        // الميلادي معزول الاتجاه (LRI…PDI) فلا تنقلب أرقامه وأقواسه داخل النص العربي
        return $h ? Hijri::format($h)." (\u{2066}".$g->format('Y-m-d')."\u{2069})" : $g->format('Y-m-d');
    }

    /** التاريخ نفسه للصفحات: الميلادي في <bdi> لا ينكسر عند الشرطة */
    public static function dateHtml(Establishment $est, string $which): HtmlString
    {
        [$g, $h] = $which === 'birth' ? [$est->legal_birth_date, $est->legal_birth_hijri] : [$est->legal_id_expiry, $est->legal_id_expiry_hijri];
        $iso = $g ? '<bdi dir="ltr" class="whitespace-nowrap">'.e($g->format('Y-m-d')).'</bdi>' : '—';

        return new HtmlString($g && $h ? e(Hijri::format($h)).' <span class="whitespace-nowrap">('.$iso.')</span>' : $iso);
    }

    /** النطاق الرسمي لروابط التوثيق في المركز السعودي للأعمال (منصة الأعمال) */
    public const SBC_HOST = 'saudibusiness.gov.sa';

    public static function sbcUrlValid(?string $url): bool
    {
        if (! is_string($url) || ! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        return empty($parts['user']) && empty($parts['pass']) && empty($parts['port'])
            && ($host === self::SBC_HOST || str_ends_with($host, '.'.self::SBC_HOST));
    }

    /** رقم وثيقة العمل الحر بصيغة واحدة: FL- ثم الأرقام (تُقبل «fl 891075461» و«891075461») */
    public static function freelanceNumber(?string $v): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $v);

        return $digits === '' ? null : 'FL-'.$digits;
    }

    /** ما يمكن توثيقه الآن بحسب نوع الكيان: cr وvat للمنشأة، وfreelance للعمل الحر، وsbc لكليهما */
    public static function claims(Establishment $est): array
    {
        $free = $est->legal_type === 'freelance';

        return array_filter([
            'cr' => $free ? null : $est->cr_number,
            'vat' => $free ? null : $est->vat_number, // العمل الحر بلا ضريبة ولا شارتها (BUG-4209، طلب حسن)
            'freelance' => $free ? $est->freelance_number : null,
            'sbc' => $est->sbc_url,
        ], 'filled');
    }

    /** بعد حفظ التاجر: إن تغيّر حقل توثيق صار الطلب «قيد المراجعة» (أو «بلا توثيق» حين لا شيء يُوثَّق) */
    public function submitted(Establishment $est, array $before): void
    {
        $changed = collect(self::FIELDS)->contains(fn ($f) => (string) ($before[$f] ?? '') !== (string) ($est->{$f} ?? ''));
        // بلا طلب توثيق مكتمل (TAS-2958) لا يصير أي تعديل في بيانات المنشأة طلبًا
        if (! $changed || $est->legal_status === 'none' || ! self::complete($est)) {
            return;
        }
        $claims = self::claims($est);
        // المعتمد مسبقًا يبقى معروضًا ما دام مطابقًا؛ الشارة التي تغيّرت قيمتها تختفي حتى تُعتمد من جديد
        $approved = array_intersect_assoc((array) $est->legal_approved, $claims);
        $pending = array_diff_assoc($claims, $approved) !== [];
        $est->forceFill([
            'legal_approved' => $approved ?: null,
            'legal_status' => $pending ? 'pending' : ($approved ? 'approved' : 'none'),
            'legal_note' => null,
            'legal_submitted_at' => $pending ? now() : $est->legal_submitted_at,
        ])->save();
        $pending && $this->notifyPlatform($est);
    }

    /**
     * قرار الأدمن. $data: legal_type وcr_number وfreelance_number وsbc_url (يصحّحها الأدمن)، وbadges[] المعتمدة، وnote.
     * approve يعتمد الشارات المختارة من القيم بعد التصحيح، وreject يسحب كل الشارات ويحفظ السبب.
     */
    public function decide(Establishment $est, string $action, array $data, int $adminId): void
    {
        if ($action === 'approve' && ($missing = self::missing($est->replicate()->forceFill([
            'legal_type' => $data['legal_type'], 'cr_number' => $data['legal_type'] === 'freelance' ? $est->cr_number : ($data['cr_number'] ?? null),
            'freelance_number' => $data['legal_type'] === 'freelance' ? self::freelanceNumber($data['freelance_number'] ?? null) : null,
        ])))) {
            throw ValidationException::withMessages(['action' => __('لا يُعتمد طلب ينقصه: :list.', ['list' => implode('، ', $missing)])]);
        }
        $est->forceFill([
            'legal_type' => $data['legal_type'],
            'cr_number' => $data['legal_type'] === 'freelance' ? $est->cr_number : ($data['cr_number'] ?? null),
            'freelance_number' => $data['legal_type'] === 'freelance' ? self::freelanceNumber($data['freelance_number'] ?? null) : null,
            'sbc_url' => $data['sbc_url'] ?? null,
        ]);
        $claims = self::claims($est);
        $approved = $action === 'approve' ? array_intersect_key($claims, array_flip((array) ($data['badges'] ?? []))) : [];
        $est->forceFill([
            'legal_approved' => $approved ?: null,
            'legal_status' => $action === 'approve' && $approved ? 'approved' : 'rejected',
            'legal_note' => $action === 'reject' ? $data['note'] : null,
            'legal_reviewed_at' => now(),
            'legal_reviewed_by' => $adminId,
        ])->save();
        // اكتمل الرقم الموحد أو وثيقة العمل الحر: تُسجَّل المنشأة لدى بوابة لفين إن كان حساب تسويتها معتمدًا (TAS-3546)
        $est->legal_status === 'approved' && app(Merchants::class)->enrollQuietly($est);
        // والاعتماد يفعّل الدفع بمدى والبطاقات وApple Pay في متاجرها تلقائيًا (TAS-3772)
        $est->legal_status === 'approved' && StoreApproval::autoEnable($est);

        $owners = User::query()->where('establishment_id', $est->id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new LegalDecision($est, $est->legal_status, $est->legal_note)));
    }
}
