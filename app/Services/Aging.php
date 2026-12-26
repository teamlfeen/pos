<?php

namespace App\Services;

use App\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * أعمار الذمم: رصيد العميل (مستحق لنا) أو المورد (مستحق علينا) موزّع على مستنداته الآجلة.
 * المفتوح من المستند = الإجمالي − المدفوع − المخصص له بسندات (اختيار يدوي للفواتير).
 * التوزيع FIFO: السداد يقفل الأقدم أول، فالرصيد القائم = آخر المبالغ الآجلة. الباقي اللي ما يغطيه
 * مستند (رصيد افتتاحي أو تسوية) يظهر «غير مرتبط بفاتورة».
 * العمر بالأيام من تاريخ الاستحقاق (بدونه = تاريخ المستند + مدة سداد الطرف).
 */
class Aging
{
    public const BUCKETS = ['current' => 'غير مستحق', 'd30' => '1-30 يوم', 'd60' => '31-60 يوم', 'd90' => '61-90 يوم', 'over' => 'أكثر من 90 يوم'];

    public static function bucket(int $overdue): string
    {
        return match (true) {
            $overdue <= 0 => 'current', $overdue <= 30 => 'd30', $overdue <= 60 => 'd60', $overdue <= 90 => 'd90', default => 'over',
        };
    }

    /**
     * @param  'customers'|'suppliers'  $side
     * @return Collection<int, array{party: object, docs: list<array>, buckets: array<string,float>, unlinked: float, total: float, overdue: float, max_days: int}>
     */
    public static function parties(int $estId, string $side, ?int $partyId = null, ?array $branchIds = null): Collection
    {
        $today = Carbon::now(config('app.display_timezone'))->startOfDay();
        $parties = DB::table('parties')->where('establishment_id', $estId)->whereNull('deleted_at')
            ->when($partyId, fn ($q) => $q->where('id', $partyId))
            ->where('balance', $side === 'customers' ? '>' : '<', 0)
            ->get(['id', 'public_id', 'code', 'name', 'phone', 'balance', 'credit_limit', 'payment_terms_days']);
        if ($parties->isEmpty()) {
            return collect();
        }

        // المستندات الآجلة (غير المسددة بالكامل) الأحدث أول
        $docs = ($side === 'customers'
            ? DB::table('invoices')->where('establishment_id', $estId)->where('kind', 'sale')->where('status', 'issued')
                ->whereIn('party_id', $parties->pluck('id'))->whereRaw('total - paid - allocated > 0.004')
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->selectRaw("id, public_id, party_id, branch_id, number, issued_at doc_date, due_date, total, total - paid - allocated open, 'invoice' type")
            : DB::table('purchases')->where('establishment_id', $estId)->where('kind', 'purchase')
                ->whereIn('party_id', $parties->pluck('id'))->whereRaw('total - paid - allocated > 0.004')
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->selectRaw("id, public_id, party_id, branch_id, number, purchase_date doc_date, due_date, total, total - paid - allocated open, 'purchase' type"))
            ->orderByDesc('doc_date')->orderByDesc('id')->get()->groupBy('party_id');
        $branches = DB::table('branches')->where('establishment_id', $estId)->pluck('name', 'id');

        return $parties->map(function ($p) use ($docs, $today, $branches) {
            $left = round(abs((float) $p->balance), 2);
            $buckets = array_fill_keys(array_keys(self::BUCKETS), 0.0);
            $list = [];
            foreach ($docs[$p->id] ?? [] as $d) {
                if ($left <= 0.004) {
                    break;
                }
                $amount = round(min($left, (float) $d->open), 2);
                $left = round($left - $amount, 2);
                $due = $d->due_date ? Carbon::parse($d->due_date) : Carbon::parse($d->doc_date)->timezone(config('app.display_timezone'))->startOfDay()->addDays((int) $p->payment_terms_days);
                $days = (int) $due->startOfDay()->diffInDays($today, false);
                $key = self::bucket($days);
                $buckets[$key] = round($buckets[$key] + $amount, 2);
                $list[] = ['id' => $d->id, 'public_id' => $d->public_id, 'type' => $d->type, 'number' => $d->number, 'branch_id' => $d->branch_id, 'branch' => $branches[$d->branch_id] ?? null,
                    'date' => substr((string) $d->doc_date, 0, 10), 'due' => $due->toDateString(),
                    'days' => $days, 'bucket' => $key, 'total' => (float) $d->total, 'open' => $amount];
            }
            $overdue = round(array_sum($buckets) - $buckets['current'], 2);

            return ['party' => $p, 'docs' => array_reverse($list), 'buckets' => $buckets, 'unlinked' => $left,
                'total' => round(abs((float) $p->balance), 2), 'overdue' => $overdue,
                'max_days' => collect($list)->max('days') ?? 0];
        })->sortByDesc(fn ($r) => [$r['overdue'], $r['total']])->values();
    }

    /** رسالة واتساب جاهزة تذكّر العميل بالمتأخر (أقدم 5 فواتير برقمها واستحقاقها) */
    public static function reminderUrl(Party $party, array $aging, string $from): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $party->phone);
        if (! $phone || $aging['side'] !== 'customers' || $aging['overdue'] <= 0) {
            return null;
        }
        if (str_starts_with($phone, '05')) {
            $phone = '966'.substr($phone, 1);
        }
        $cur = \App\Support\Currency::text($party->establishment?->currency);
        $late = collect($aging['docs'])->where('days', '>', 0);
        $lines = $late->take(5)->map(fn ($d) => "• {$d['number']} — ".number_format($d['open'], 2)." {$cur} (استحقت {$d['due']})")->implode("\n");
        $more = $late->count() > 5 ? "\nو".($late->count() - 5).' فواتير أخرى' : '';
        $text = "السلام عليكم {$party->name}،\nنذكّركم بمبالغ متأخرة السداد لدى {$from} بإجمالي ".number_format($aging['overdue'], 2)." {$cur}:\n{$lines}{$more}\n"
            .'إجمالي الرصيد المستحق: '.number_format($aging['total'], 2).' '.$cur.'.'
            .($party->statement_token ? "\nكشف الحساب: ".$party->statementUrl() : '')."\nشاكرين تعاونكم.";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    /** ملخص طرف واحد لصفحته */
    public static function forParty(Party $party): ?array
    {
        $side = (float) $party->balance > 0 ? 'customers' : ((float) $party->balance < 0 ? 'suppliers' : null);

        return $side ? (self::parties($party->establishment_id, $side, $party->id)->first() + ['side' => $side]) : null;
    }
}
