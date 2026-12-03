<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\LegalDecision;
use App\Notifications\PlatformEvent;
use App\Support\SaudiId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
    public const REQUEST_FIELDS = ['legal_type', 'cr_number', 'freelance_number', 'sbc_url', 'legal_doc_path', 'legal_id_number', 'legal_id_name', 'legal_id_role'];

    public const ID_ROLES = ['owner' => 'المالك', 'delegate' => 'مفوض عن المنشأة'];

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
        if (! SaudiId::valid($est->legal_id_number)) {
            $out['id_number'] = __('رقم هوية المالك أو المفوض');
        }
        if (mb_strlen(trim((string) $est->legal_id_name)) < 3) {
            $out['id_name'] = __('الاسم كما في الهوية');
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
    public function request(Establishment $est, array $data, ?UploadedFile $document): bool
    {
        $free = $data['legal_type'] === 'freelance';
        // نفاذ (TAS-2961): لا يُرسل الطلب إلا بعد نجاح نفاذ لرقم الهوية نفسه، والاسم الرسمي منه لا من الإدخال
        if (Nafath::enabled()) {
            if (! Nafath::verifiedFor($est, $data['id_number'] ?? null)) {
                throw ValidationException::withMessages(['id_number' => __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.')]);
            }
            $data['id_name'] = $est->legal_nafath_name ?: ($data['id_name'] ?? '');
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
        if (! $document && ($est->legal_doc_type !== $data['legal_type'] || ! $est->legal_doc_path)) {
            throw ValidationException::withMessages(['document' => $free ? __('أرفق ملف وثيقة العمل الحر.') : __('أرفق ملف السجل التجاري.')]);
        }
        $changed = $document || collect($values)->contains(fn ($v, $k) => (string) $v !== (string) ($est->{$k} ?? ''));
        if (! $changed && $est->legal_status !== 'none') {
            return false;
        }

        $old = $est->legal_doc_path;
        DB::transaction(function () use ($est, $values, $document, $old) {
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
        $admins = PlatformAdmin::query()->where('is_active', true)->get();
        $free = $est->legal_type === 'freelance';
        $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'طلب توثيق منشأة', [
            'نوع الكيان: '.(Establishment::LEGAL_TYPES[$est->legal_type] ?? $est->legal_type).'.',
            ($free ? 'وثيقة العمل الحر: '.$est->freelance_number : 'الرقم الموحد: '.$est->cr_number).'.',
            'هوية '.(self::ID_ROLES[$est->legal_id_role] ?? 'المالك').': '.$est->legal_id_number.' ('.$est->legal_id_name.').',
            Nafath::verifiedFor($est, $est->legal_id_number) ? 'متحقق عبر نفاذ: '.$est->legal_nafath_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').'.' : 'لم يُتحقق عبر نفاذ.',
            'راجع الوثيقة والهوية ومطابقة الاسم ثم اعتمد الشارات الصحيحة من صفحة المتجر.',
        ])));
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
            'vat' => $est->vat_number,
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

        $owners = User::query()->where('establishment_id', $est->id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new LegalDecision($est, $est->legal_status, $est->legal_note)));
    }
}
