<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchaseOrderAdvance;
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
        $rows = collect()
            ->merge(Invoice::where('party_id', $party->id)->where('status', 'issued')->whereIn('kind', Invoice::SALES_KINDS)->get()->map(fn ($i) => [
                'date' => $i->issued_at, 'doc' => $i->number,
                'url' => $public ? ($i->public_token ? route('invoices.public', $i->public_token) : null) : route('invoices.show', $i),
                'desc' => $i->kind === 'sale' ? 'فاتورة بيع' : 'إشعار دائن',
                'debit' => $i->kind === 'sale' ? (float) $i->total : 0, 'credit' => $i->kind === 'sale' ? (float) $i->paid : (float) $i->total - (float) $i->paid,
            ]))
            ->merge(Purchase::where('party_id', $party->id)->get()->map(fn ($p) => [
                'date' => $p->created_at, 'doc' => $p->number, 'url' => null, 'desc' => $p->isReturn() ? 'مردود مشتريات' : 'فاتورة مشتريات',
                // المردود عكس الفاتورة: يقل المستحق للمورد، والمسترد نقدًا منه يلغي أثره
                'debit' => (float) ($p->isReturn() ? $p->total : $p->paid), 'credit' => (float) ($p->isReturn() ? $p->paid : $p->total),
            ]))
            ->merge(CashMovement::with('cheque')->where('party_id', $party->id)->whereIn('category', ['customer_payment', 'supplier_payment'])->get()->map(fn ($m) => [
                'date' => $m->created_at, 'doc' => $m->voucher_number ?? $m->reference,
                'url' => $m->voucher_token ? ($public ? $m->voucherPublicUrl() : route('vouchers.show', $m)) : null,
                'desc' => ($m->reversal_of_id
                        ? ($m->method === 'cheque' && str_contains((string) $m->description, 'شيك مرتد') ? 'ارتداد شيك — '.$m->reference : 'إلغاء '.CashMovement::CATEGORIES[$m->category].' '.$m->reference)
                        : CashMovement::CATEGORIES[$m->category].' — '.($m->cheque ? $m->cheque->summary() : $m->methodLabel().($m->voucher_number && $m->reference ? ' · '.$m->reference : '')))
                    .($m->cancelled_at ? ' (ملغي)' : ''),
                'debit' => $m->direction === 'out' ? (float) $m->amount : 0, 'credit' => $m->direction === 'in' ? (float) $m->amount : 0,
            ]))
            ->merge(PurchaseOrderAdvance::with('purchaseOrder:id,number')->where('party_id', $party->id)->where('kind', 'credited')->get()->map(fn ($a) => [
                'date' => $a->created_at, 'doc' => $a->purchaseOrder?->number, 'url' => $public ? null : route('purchase-orders.show', $a->purchase_order_id),
                'desc' => 'تحويل دفعة مقدمة لرصيد المورد', 'debit' => (float) $a->amount, 'credit' => 0,
            ]))
            ->when((float) $party->opening_balance, fn ($c) => $c->prepend([
                // الرصيد المنقول من النظام السابق: أول سطر في الكشف
                'date' => ($party->opening_balance_on ?? $party->created_at)->copy()->startOfDay(), 'doc' => null, 'url' => null, 'desc' => 'رصيد افتتاحي',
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

        return $after->prepend(['date' => $from, 'doc' => null, 'url' => null, 'desc' => 'رصيد سابق', 'debit' => 0, 'credit' => 0, 'balance' => $before->last()['balance'], 'opening' => true]);
    }
}
