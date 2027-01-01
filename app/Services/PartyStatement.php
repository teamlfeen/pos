<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\InsuranceClaimLine;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchaseOrderAdvance;
use App\Support\StoreDomain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** كشف حساب الطرف: الفواتير (مدين) والمرتجعات والسندات (دائن) بترتيب زمني ورصيد متراكم */
class PartyStatement
{
    /**
     * $public: روابط المستندات للعميل (رابط الفاتورة العام) بدل صفحات النظام.
     * $from: الحركات قبله تتجمع في سطر «رصيد سابق».
     */
    public static function rows(Party $party, bool $public = false, ?Carbon $from = null): Collection
    {
        // الفرع الذي أصدر المستند (طلب الشراء أو البيع أو السند)
        $branches = Branch::where('establishment_id', $party->establishment_id)->pluck('name', 'id');
        $rows = collect()
            ->merge(Invoice::where('party_id', $party->id)->where('status', 'issued')->whereIn('kind', Invoice::SALES_KINDS)->get()->map(fn ($i) => [
                'date' => $i->issued_at, 'doc' => $i->number, 'branch' => $branches[$i->branch_id] ?? null,
                'url' => $public ? ($i->public_token ? StoreDomain::route('invoices.public', $i->public_token) : null) : route('invoices.show', $i),
                'desc' => $i->kind === 'sale' ? __('فاتورة بيع') : __('إشعار دائن'),
                'debit' => $i->kind === 'sale' ? (float) $i->total : 0, 'credit' => $i->kind === 'sale' ? (float) $i->paid : (float) $i->total - (float) $i->paid,
            ]))
            // شركة التأمين الطبي (TAS-2979): حصتها من فواتير المرضى مدينة، والمرفوض من مطالباتها دائن
            ->merge(InsuranceClaimLine::with('invoice', 'party', 'claim')
                ->whereHas('company', fn ($q) => $q->where('party_id', $party->id))->get()->flatMap(fn ($l) => array_filter([[
                    'date' => $l->created_at, 'doc' => $l->invoice->number, 'branch' => null,
                    'url' => $public ? null : route('invoices.show', $l->invoice), 'desc' => __('حصة التأمين — :patient', ['patient' => $l->party->name]),
                    'debit' => (float) $l->amount, 'credit' => 0,
                ], (float) $l->rejected > 0 ? [
                    'date' => $l->claim?->responded_at ?? $l->updated_at, 'doc' => $l->claim?->number, 'branch' => null, 'url' => null,
                    'desc' => __('مرفوض من المطالبة — :reason', ['reason' => $l->reject_reason]), 'debit' => 0, 'credit' => (float) $l->rejected,
                ] : null])))
            ->merge(Purchase::where('party_id', $party->id)->get()->map(fn ($p) => [
                'date' => $p->created_at, 'doc' => $p->number, 'branch' => $branches[$p->branch_id] ?? null, 'url' => null, 'desc' => $p->isReturn() ? __('مردود مشتريات') : __('فاتورة مشتريات'),
                // المردود عكس الفاتورة: يقل المستحق للمورد، والمسترد نقدًا منه يلغي أثره
                'debit' => (float) ($p->isReturn() ? $p->total : $p->paid), 'credit' => (float) ($p->isReturn() ? $p->paid : $p->total),
            ]))
            ->merge(CashMovement::with('cheque')->where('party_id', $party->id)->whereIn('category', ['customer_payment', 'supplier_payment'])->get()->map(fn ($m) => [
                'date' => $m->created_at, 'doc' => $m->voucher_number ?? $m->reference, 'branch' => $branches[$m->branch_id] ?? null,
                'url' => $m->voucher_token ? ($public ? $m->voucherPublicUrl() : route('vouchers.show', $m)) : null,
                'desc' => ($m->reversal_of_id
                        ? ($m->method === 'cheque' && str_contains((string) $m->description, 'شيك مرتد') ? __('ارتداد شيك — :reference', ['reference' => (string) $m->reference]) : __('إلغاء :category :reference', ['category' => __(CashMovement::CATEGORIES[$m->category]), 'reference' => (string) $m->reference]))
                        : __(CashMovement::CATEGORIES[$m->category]).' — '.($m->cheque ? $m->cheque->summary() : $m->methodLabel().($m->voucher_number && $m->reference ? ' · '.$m->reference : '')))
                    .($m->cancelled_at ? ' '.__('(ملغي)') : ''),
                'debit' => $m->direction === 'out' ? (float) $m->amount : 0, 'credit' => $m->direction === 'in' ? (float) $m->amount : 0,
            ]))
            ->merge(PurchaseOrderAdvance::with('purchaseOrder:id,public_id,number')->where('party_id', $party->id)->where('kind', 'credited')->get()->map(fn ($a) => [
                'date' => $a->created_at, 'doc' => $a->purchaseOrder?->number, 'url' => $public ? null : route('purchase-orders.show', $a->purchaseOrder),
                'desc' => __('تحويل دفعة مقدمة لرصيد المورد'), 'debit' => (float) $a->amount, 'credit' => 0,
            ]))
            ->when((float) $party->opening_balance, fn ($c) => $c->prepend([
                // الرصيد المنقول من النظام السابق: أول سطر في الكشف
                'date' => ($party->opening_balance_on ?? $party->created_at)->copy()->startOfDay(), 'doc' => null, 'url' => null, 'desc' => __('رصيد افتتاحي'),
                'debit' => max(0, (float) $party->opening_balance), 'credit' => max(0, -(float) $party->opening_balance),
            ]))
            ->sortBy('date')->values();

        $running = 0;
        $rows = $rows->map(function ($r) use (&$running) {
            $running += $r['debit'] - $r['credit'];

            return $r + ['balance' => round($running, 2)];
        });

        if (! $from) {
            return $rows;
        }
        $before = $rows->filter(fn ($r) => $r['date'] < $from);
        $after = $rows->reject(fn ($r) => $r['date'] < $from)->values();
        if ($before->isEmpty()) {
            return $after;
        }

        return $after->prepend(['date' => $from, 'doc' => null, 'url' => null, 'desc' => __('رصيد سابق'), 'debit' => 0, 'credit' => 0, 'balance' => $before->last()['balance'], 'opening' => true]);
    }
}
