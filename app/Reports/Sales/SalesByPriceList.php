<?php

namespace App\Reports\Sales;

use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * المبيعات حسب قائمة الأسعار (المطبّقة على الفاتورة؛ المرتجع يتبع فاتورته الأصلية) أو حسب مجموعة العميل الحالية.
 * التوفير = مجموع (السعر الأساسي − سعر القائمة) × الكمية على أسطر البيع، أي الخصم اللي أعطته القائمة.
 */
class SalesByPriceList extends SalesBreakdown
{
    public const VIEWS = ['list' => 'حسب قائمة الأسعار', 'group' => 'حسب مجموعة العملاء'];

    public static function key(): string { return 'sales-by-price-list'; }

    public static function title(): string { return __('المبيعات حسب قائمة الأسعار'); }

    public static function description(): string { return __('مبيعات الجملة والشركات وكل قائمة أسعار أو مجموعة عملاء: الصافي، الربح، الهامش، والتوفير الممنوح للعملاء.'); }

    public function filters(): array { return ['range', 'branch', 'pricing_view', 'invoice_type']; }

    private function byGroup(ReportContext $ctx): bool
    {
        return $ctx->str('pricing_view', array_keys(self::VIEWS), 'list') === 'group';
    }

    private ?bool $group = null;

    protected function dimensionLabel(): string { return $this->group ? __('مجموعة العملاء') : __('قائمة الأسعار'); }

    protected function dimension(Builder $q): array
    {
        if ($this->group) {
            $q->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')->leftJoin('customer_groups', 'customer_groups.id', '=', 'parties.customer_group_id');

            return ['COALESCE(customer_groups.id, 0)', 'COALESCE(customer_groups.name, '.DB::escape(__('بدون مجموعة')).')'];
        }
        $q->leftJoin('invoices as orig', 'orig.id', '=', 'invoices.original_invoice_id')
            ->leftJoin('price_lists', 'price_lists.id', '=', DB::raw('COALESCE(invoices.price_list_id, orig.price_list_id)'));

        return ['COALESCE(price_lists.id, 0)', 'COALESCE(price_lists.name, '.DB::escape(__('سعر التجزئة (بدون قائمة)')).')'];
    }

    public function columns(ReportContext $ctx): array
    {
        $this->group = $this->byGroup($ctx);
        $c = parent::columns($ctx);

        return array_slice($c, 0, 1, true) + ['customers' => [__('العملاء'), 'int']] + array_slice($c, 1, 5, true)
            + ['saving' => [__('التوفير للعملاء'), 'money'], 'saving_pct' => [__('التوفير %'), 'percent']] + array_slice($c, 6, null, true);
    }

    public function rows(ReportContext $ctx): Collection
    {
        $this->group = $this->byGroup($ctx);
        $base = parent::rows($ctx);

        $q = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'), ['sale']);
        [$key] = $this->dimension($q);
        $extra = $q->groupBy(DB::raw($key))
            ->selectRaw("$key k, COUNT(DISTINCT invoices.party_id) customers, SUM(invoice_items.price_list_saving) saving, SUM(invoice_items.line_total) gross")
            ->get()->keyBy('k');

        return $base->map(function ($r) use ($extra) {
            $e = $extra[$r['_k']] ?? null;
            $saving = round((float) ($e->saving ?? 0), 2);
            $gross = (float) ($e->gross ?? 0) + $saving;

            return array_slice($r, 0, 1, true) + ['customers' => (int) ($e->customers ?? 0)] + $r
                + ['saving' => $saving, 'saving_pct' => self::margin($saving, $gross), '_gross' => $gross];
        });
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            $t['saving_pct'] = self::margin($t['saving'], $rows->sum('_gross'));
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        if (! $t) {
            return [];
        }
        $listed = $rows->filter(fn ($r) => (int) $r['_k'] !== 0);

        return [
            [__('صافي المبيعات'), $t['net'], 'money', null],
            [$this->group ? __('مبيعات المجموعات') : __('مبيعات القوائم'), $listed->sum('net'), 'money', null],
            [__('التوفير الممنوح'), $t['saving'], 'money', 'warn'],
            [__('مجمل الربح'), $t['profit'], 'money', 'good'],
        ];
    }
}
