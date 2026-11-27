<?php

namespace App\Zatca;

use App\Models\Invoice;
use App\Models\ZatcaEgsUnit;
use Illuminate\Support\Facades\DB;

/**
 * يرسل الفواتير الموقّعة للهيئة بالترتيب (ICV): المبسطة إبلاغ، والضريبية اعتماد.
 * المؤقت (انقطاع/429/5xx) يعاد بعد 1د، 5د، 15د، 1س، 3س، 6س ثم «مرفوض للمراجعة»؛
 * 401/403 يوقف الوحدة ويعيد الفحص بعد 6 ساعات؛ 303 في الاعتماد = الاعتماد متوقف فتُبلَّغ بدلًا منه.
 */
class Reporter
{
    public const BACKOFF_MINUTES = [1, 5, 15, 60, 180, 360];

    public const PENDING = ['pending_report', 'pending_clearance'];

    /** @return array{sent:int, accepted:int, failed:int} */
    public function run(int $limit = 50, ?int $invoiceId = null): array
    {
        $stats = ['sent' => 0, 'accepted' => 0, 'failed' => 0];
        $q = Invoice::whereIn('zatca_status', self::PENDING)->whereNotNull('zatca_xml')
            ->where(fn ($w) => $w->whereNull('zatca_next_attempt_at')->orWhere('zatca_next_attempt_at', '<=', now()))
            ->orderBy('zatca_egs_unit_id')->orderBy('zatca_icv')->limit($limit);
        if ($invoiceId) {
            $q->whereKey($invoiceId);
        }

        foreach ($q->get() as $invoice) {
            $result = $this->submit($invoice);
            if ($result === null) {
                continue;
            }
            $stats['sent']++;
            $stats[in_array($result, ['reported', 'reported_warnings', 'cleared', 'cleared_warnings'], true) ? 'accepted' : 'failed']++;
        }

        return $stats;
    }

    /** يرجّع الحالة الجديدة، أو null لو ما انرسلت (وحدة موقوفة أو حجزها عامل ثاني) */
    public function submit(Invoice $invoice): ?string
    {
        $egs = ZatcaEgsUnit::find($invoice->zatca_egs_unit_id);
        if (! $egs || ! in_array($egs->status, ['active', 'deactivated'], true)) {
            $invoice->forceFill(['zatca_next_attempt_at' => now()->addHours(6)])->save();

            return null;
        }
        // حجز دقيقتين عشان ما يرسلها عاملين بنفس الوقت
        $claimed = Invoice::whereKey($invoice->id)->whereIn('zatca_status', self::PENDING)
            ->where(fn ($w) => $w->whereNull('zatca_next_attempt_at')->orWhere('zatca_next_attempt_at', '<=', now()))
            ->update(['zatca_next_attempt_at' => now()->addMinutes(2)]);
        if (! $claimed) {
            return null;
        }

        $clearance = $invoice->zatca_status === 'pending_clearance';
        [$status, $json] = (new ApiClient($egs->environment))->submit($egs->credentials(), $clearance, $invoice->zatca_hash, $invoice->uuid, $invoice->zatca_xml);
        $previous = $invoice->zatcaSubmissions()->latest('id')->value('http_status');
        $outcome = self::classify($status, $json, $clearance, $previous !== null && ((int) $previous === 0 || (int) $previous === 429 || (int) $previous >= 500));

        return DB::transaction(function () use ($invoice, $egs, $status, $json, $clearance, $outcome) {
            $warnings = $json['validationResults']['warningMessages'] ?? [];
            $invoice->zatcaSubmissions()->create([
                'endpoint' => $clearance ? 'clearance' : 'reporting', 'http_status' => $status, 'result' => $outcome,
                'warnings' => $warnings ?: null, 'errors' => ($json['validationResults']['errorMessages'] ?? $json['errorMessages'] ?? null) ?: null,
                'created_at' => now(),
            ]);
            $attempts = $invoice->zatca_attempts + 1;
            $fill = ['zatca_attempts' => $attempts, 'zatca_response' => self::summary($status, $json)];

            switch ($outcome) {
                case 'accepted':
                    $fill += ['zatca_status' => ($clearance ? 'cleared' : 'reported').($warnings ? '_warnings' : ''), 'zatca_reported_at' => now(), 'zatca_next_attempt_at' => null];
                    if ($clearance && ! empty($json['clearedInvoice'])) {
                        // الهيئة ترجع الفاتورة المعتمدة بختمها وQR جديد
                        $fill['zatca_xml'] = $json['clearedInvoice'];
                        $fill['zatca_qr'] = self::qrFromXml(base64_decode($json['clearedInvoice'])) ?? $invoice->zatca_qr;
                    }
                    break;
                case 'switched_off':
                    $fill += ['zatca_status' => 'pending_report', 'zatca_next_attempt_at' => now()];
                    break;
                case 'auth_failed':
                    if ($egs->status !== 'deactivated') {
                        $egs->forceFill(['status' => 'suspended', 'last_error' => ['step' => 'report', 'status' => $status, 'message' => Onboarding::message($json)]])->save();
                    }
                    $fill += ['zatca_next_attempt_at' => now()->addHours(6)];
                    break;
                case 'transient':
                    $fill += $attempts >= count(self::BACKOFF_MINUTES)
                        ? ['zatca_status' => 'rejected', 'zatca_next_attempt_at' => null]
                        : ['zatca_next_attempt_at' => now()->addMinutes(self::BACKOFF_MINUTES[$attempts - 1])];
                    break;
                default: // rejected
                    $fill += ['zatca_status' => 'rejected', 'zatca_next_attempt_at' => null];
            }
            $invoice->forceFill($fill)->save();

            return $invoice->zatca_status;
        });
    }

    /** accepted | switched_off | auth_failed | transient | rejected */
    public static function classify(int $status, array $json, bool $clearance, bool $previousUnconfirmed = false): string
    {
        $state = strtoupper((string) ($json[$clearance ? 'clearanceStatus' : 'reportingStatus'] ?? ''));
        if ($status > 0 && $status < 300 && $state === ($clearance ? 'CLEARED' : 'REPORTED')) {
            return 'accepted';
        }
        if ($clearance && $status === 303) {
            return 'switched_off';
        }
        if ($status === 401 || $status === 403) {
            return 'auth_failed';
        }
        if ($status === 0 || $status === 429 || $status >= 500) {
            return 'transient';
        }
        // ردّ مكرر بعد محاولة ما وصلنا ردها = انقبلت فعلًا
        if ($previousUnconfirmed && ($status === 409 || ($status >= 400 && preg_match('/already|duplicate/i', json_encode($json))))) {
            return 'accepted';
        }

        return 'rejected';
    }

    /** QR من XML معتمد (AdditionalDocumentReference ID=QR) */
    public static function qrFromXml(string $xml): ?string
    {
        return preg_match('#<cbc:ID>QR</cbc:ID>\s*<cac:Attachment>\s*<cbc:EmbeddedDocumentBinaryObject[^>]*>([^<]+)<#', $xml, $m) ? trim($m[1]) : null;
    }

    private static function summary(int $status, array $json): array
    {
        $v = $json['validationResults'] ?? [];

        return [
            'http' => $status,
            'status' => $json['reportingStatus'] ?? $json['clearanceStatus'] ?? null,
            'warnings' => array_map(fn ($m) => trim(($m['code'] ?? '').' '.($m['message'] ?? '')), $v['warningMessages'] ?? []),
            'errors' => array_map(fn ($m) => trim(($m['code'] ?? '').' '.($m['message'] ?? '')), $v['errorMessages'] ?? $json['errorMessages'] ?? []),
        ];
    }
}
