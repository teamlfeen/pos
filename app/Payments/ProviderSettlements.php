<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use App\Models\ProviderSettlement;
use App\Services\StorePayments;
use App\Support\Spreadsheet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * تسويات تابي وتمارا لحساب المنصة (TAS-3089). المزود يحوّل إلى المنصة ما حصّله ناقص عمولته ومردوداته (تابي كل اثنين)،
 * ومعه تقرير تسوية بسطر لكل عملية. استيراد التقرير يطابق كل سطر بيع مع دفعة متجر بحساب المنصة (معرّف المزود أولًا، ثم رقمنا المرجعي)،
 * فتُعلَّم الدفعة «وصلت من المزود» وتُحفظ عمولته الفعلية، ويُتاح مبلغها للتاجر في دورة التسوية (StorePayments::availableAt).
 *
 * تقرير تابي: الجدول بعد ترويسة (Statement # والتاريخ)، والأعمدة بأسمائها لا بمواقعها (Payment ID، Order Number، Type،
 * Order Amount، Total Deduction، Transferred amount)، وأسطر الملخص (Payout fee) بلا معرّف تدخل في الصافي، وسطر الإجمالي يُهمل.
 * تقرير تمارا (أو أي CSV) بالمبدأ نفسه: عمود معرّف الطلب لدى المزود أو رقمنا المرجعي، والمبلغ، والصافي إن وُجد.
 */
class ProviderSettlements
{
    public const PROVIDERS = ['tabby' => 'تابي', 'tamara' => 'تمارا'];

    /** أسماء الأعمدة المقبولة بعد التوحيد (حروف إنجليزية وأرقام فقط) */
    private const COLUMNS = [
        'id' => ['paymentid', 'tabbypaymentid', 'tamaraorderid', 'orderid', 'tamaraid'],
        'ref' => ['ordernumber', 'orderreferenceid', 'orderreference', 'merchantorderreferenceid', 'merchantorderreference', 'merchantorderid', 'referenceid', 'reference'],
        'type' => ['type', 'transactiontype'],
        'amount' => ['orderamount', 'amount', 'capturedamount', 'grossamount', 'totalamount'],
        'fee' => ['totaldeduction', 'totalfees', 'totalfee', 'fees', 'fee', 'commission'],
        'net' => ['transferredamount', 'netamount', 'settlementamount', 'payoutamount', 'net'],
        'label' => ['producttype'],
    ];

    /** @throws ValidationException */
    public function import(string $provider, string $path, string $name, ?int $adminId = null): ProviderSettlement
    {
        try {
            $rows = Spreadsheet::raw($path, $name);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        [$head, $cols] = $this->header($rows);
        $reference = Str::limit($this->meta($rows, $head, 'statement') ?: pathinfo($name, PATHINFO_FILENAME), 80, '');
        if (ProviderSettlement::where('provider', $provider)->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['file' => __('استُورد كشف التسوية «:ref» من قبل.', ['ref' => $reference])]);
        }
        $cell = fn (array $r, string $k) => isset($cols[$k]) ? trim((string) ($r[$cols[$k]] ?? '')) : '';
        $lines = [];
        $net = 0.0;
        $hasNet = isset($cols['net']);
        foreach (array_slice($rows, $head + 1) as $r) {
            $id = $cell($r, 'id');
            $id = preg_match('/^[0-]+$/', $id) ? '' : $id; // التحويل المباشر بمعرّف أصفار
            $ref = $cell($r, 'ref');
            $type = Str::lower($cell($r, 'type'));
            if ($id === '' && $ref === '' && $type === '' && $cell($r, 'label') === '') {
                continue; // سطر الإجمالي أو الملاحظة
            }
            $net += $hasNet ? self::number($cell($r, 'net')) : 0.0;
            if ($id === '' && $ref === '') {
                continue; // سطر ملخص (رسوم التحويل وغيرها): في الصافي فقط
            }
            $amount = self::number($cell($r, 'amount'));
            $refund = str_contains($type, 'refund') || $amount < 0;
            $lines[] = ['id' => $id, 'ref' => $ref, 'type' => $type ?: ($refund ? 'refund' : 'sale'), 'refund' => $refund, 'amount' => $amount, 'fee' => abs(self::number($cell($r, 'fee')))];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['file' => __('لا توجد في الملف عمليات بمعرّف دفعة أو رقم طلب.')]);
        }
        $gross = round(array_sum(array_map(fn ($l) => $l['refund'] ? 0 : $l['amount'], $lines)), 2);
        $refunds = round(-array_sum(array_map(fn ($l) => $l['refund'] ? $l['amount'] : 0, $lines)), 2);
        $amount = $hasNet ? round($net, 2) : round($gross - $refunds - array_sum(array_column($lines, 'fee')), 2);

        return DB::transaction(function () use ($provider, $reference, $rows, $head, $name, $adminId, $lines, $gross, $refunds, $amount) {
            $settlement = ProviderSettlement::create(['provider' => $provider, 'reference' => $reference, 'paid_on' => self::date($this->meta($rows, $head, 'date')),
                'amount' => $amount, 'gross' => $gross, 'refunds' => $refunds, 'fees' => round($gross - $refunds - $amount, 2), 'rows' => count($lines),
                'file_name' => Str::limit($name, 190, ''), 'platform_admin_id' => $adminId]);
            $matched = 0;
            $unmatched = [];
            foreach ($lines as $l) {
                $p = $this->payment($provider, $l['id'], $l['ref']);
                if (! $p) {
                    $unmatched[] = implode(' · ', array_filter([Str::limit($l['ref'], 40, ''), Str::limit($l['id'], 40, ''), $l['type'], number_format($l['amount'], 2, '.', '')]));
                    continue;
                }
                $matched++;
                if ($l['refund']) {
                    continue; // المرتجع خُصم من المحفظة عند الاسترداد؛ سطره هنا للمطابقة فقط
                }
                $p->update(['provider_settled_at' => $p->provider_settled_at ?? now(), 'provider_settlement_id' => $p->provider_settlement_id ?? $settlement->id,
                    'provider_fee' => $l['fee'] > 0 ? $l['fee'] : $p->provider_fee]);
                StorePayments::refreshAvailability($p);
            }
            $settlement->update(['matched' => $matched, 'unmatched' => array_slice($unmatched, 0, 200) ?: null]);

            return $settlement;
        });
    }

    /** دفعات التقسيط بحساب المنصة المدفوعة التي لم تصل تسويتها من المزود بعد */
    public static function awaiting(?string $provider = null)
    {
        return OnlinePayment::where('purpose', 'store_order')->where('mode', 'platform')->whereIn('provider', $provider ? [$provider] : array_keys(self::PROVIDERS))
            ->where('status', 'paid')->whereNull('provider_settled_at')->whereRaw('refunded_amount < amount');
    }

    /** لكل مزود: مجموع ما لم يصل بعد (بعد المسترد) وعدد دفعاته وأقدمها @return array<string, array{amount: float, count: int, oldest: ?Carbon}> */
    public static function awaitingSummary(): array
    {
        $rows = self::awaiting()->groupBy('provider')->selectRaw('provider, COUNT(*) AS n, SUM(amount - refunded_amount) AS due, MIN(paid_at) AS oldest')->get()->keyBy('provider');

        return array_map(fn ($k) => ['amount' => round((float) ($rows[$k]->due ?? 0), 2), 'count' => (int) ($rows[$k]->n ?? 0),
            'oldest' => ($rows[$k]->oldest ?? null) ? Carbon::parse($rows[$k]->oldest) : null], array_combine(array_keys(self::PROVIDERS), array_keys(self::PROVIDERS)));
    }

    /** دفعة المتجر بحساب المنصة لهذا السطر: معرّف المزود (gateway_id) ثم رقمنا المرجعي */
    private function payment(string $provider, string $id, string $ref): ?OnlinePayment
    {
        $q = fn () => OnlinePayment::where('purpose', 'store_order')->where('mode', 'platform')->where('provider', $provider)->where(fn ($q) => $q->whereNull('gateway')->orWhere('gateway', '!=', 'lfeen'));

        return ($id !== '' ? $q()->where('gateway_id', $id)->first() : null) ?? ($ref !== '' ? $q()->where('merchant_reference', $ref)->first() : null);
    }

    /** صف العناوين: أول صف فيه عمود معرّف أو رقم طلب، وفهارس الأعمدة المعروفة @return array{int, array<string,int>} */
    private function header(array $rows): array
    {
        foreach (array_slice($rows, 0, 40, true) as $i => $r) {
            $norm = array_map(fn ($v) => preg_replace('/[^a-z0-9]/', '', Str::lower((string) $v)), $r);
            $cols = [];
            foreach (self::COLUMNS as $k => $names) {
                foreach ($names as $n) {
                    if (($c = array_search($n, $norm, true)) !== false) {
                        $cols[$k] = $c;
                        break;
                    }
                }
            }
            if (isset($cols['id']) || isset($cols['ref'])) {
                return [$i, $cols];
            }
        }

        throw ValidationException::withMessages(['file' => __('لم يُعثر في الملف على عمود معرّف الدفعة (Payment ID أو Order ID) أو رقم الطلب (Order Number).')]);
    }

    /** قيمة من ترويسة التقرير قبل الجدول: «Statement #» أو «Date» */
    private function meta(array $rows, int $head, string $key): ?string
    {
        foreach (array_slice($rows, 0, $head) as $r) {
            $r = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $r), fn ($v) => $v !== ''));
            if ($r && str_starts_with(preg_replace('/[^a-z]/', '', Str::lower($r[0])), $key) && isset($r[1])) {
                return $r[1];
            }
        }

        return null;
    }

    /** رقم من التقرير: فواصل الآلاف، وعلامة الطرح الطباعية (−)، والأقواس للسالب */
    public static function number(string $v): float
    {
        $v = str_replace(['−', '–', ',', ' ', "\u{00A0}"], ['-', '-', '', '', ''], trim($v));
        if (preg_match('/^\((.+)\)$/', $v, $m)) {
            $v = '-'.$m[1];
        }

        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** تاريخ التقرير DD/MM/YYYY أو YYYY-MM-DD أو رقم تاريخ إكسل */
    private static function date(?string $v): ?string
    {
        $v = trim((string) $v);

        return match (true) {
            $v === '' => null,
            (bool) preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $v, $m) => sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]),
            (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) => "$m[1]-$m[2]-$m[3]",
            is_numeric($v) && (float) $v > 20000 => now()->setDate(1899, 12, 30)->addDays((int) $v)->toDateString(),
            default => null,
        };
    }
}
