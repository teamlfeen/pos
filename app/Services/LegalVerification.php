<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\LegalDecision;
use App\Notifications\PlatformEvent;
use Illuminate\Support\Facades\Notification;

/**
 * توثيق المنشأة (TAS-2787): التاجر يكتب نوع الكيان وأرقامه ورابط منصة الأعمال، فتصير «قيد المراجعة» ويُبلَّغ مشرفو المنصة.
 * الأدمن يعتمد ما صحّ منها (لقطة legal_approved) أو يرفض بسبب، والمتجر يعرض شارات اللقطة المعتمدة فقط.
 */
class LegalVerification
{
    /** الحقول التي يغيّر تعديلها حالة التوثيق */
    public const FIELDS = ['legal_type', 'cr_number', 'vat_number', 'freelance_number', 'sbc_url'];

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
        if (! $changed) {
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
        if ($pending) {
            $admins = PlatformAdmin::query()->where('is_active', true)->get();
            $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($est, 'طلب توثيق منشأة', [
                'نوع الكيان: '.(Establishment::LEGAL_TYPES[$est->legal_type] ?? $est->legal_type).'.',
                'راجع الأرقام ورابط منصة الأعمال ثم اعتمد الشارات الصحيحة من صفحة المتجر.',
            ])));
        }
    }

    /**
     * قرار الأدمن. $data: legal_type وcr_number وfreelance_number وsbc_url (يصحّحها الأدمن)، وbadges[] المعتمدة، وnote.
     * approve يعتمد الشارات المختارة من القيم بعد التصحيح، وreject يسحب كل الشارات ويحفظ السبب.
     */
    public function decide(Establishment $est, string $action, array $data, int $adminId): void
    {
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
