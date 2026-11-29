<?php

namespace App\Support;

use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CustomerDeposit;
use App\Models\EmployeeAdvance;
use App\Models\EosSettlement;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Party;
use App\Models\PayrollRun;
use App\Models\PriceList;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\RegisterSession;
use App\Models\RestaurantOrder;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\WorkOrder;

/**
 * رابط آخر مستند من كل نوع لمعاينة قوالب الطباعة (صفحة /settings/print): [format => رابط الطباعة].
 * فارغ إن لم يوجد مستند بعد. إذن الاستلام بلا معاينة لأن فتحه يسجّل طباعة نسخة.
 */
class PrintSamples
{
    /** @return array{label: ?string, urls: array<string, string>} */
    public static function for(Establishment $est, string $doc): array
    {
        $latest = fn (string $model, array $where = []) => $model::where('establishment_id', $est->id)->where($where)->latest('id')->first();
        $one = fn ($m, string $route, array $extra = []) => $m ? ['a4' => route($route, [$m] + $extra)] : [];

        [$m, $urls] = match ($doc) {
            'invoice' => [$i = $latest(Invoice::class, ['status' => 'issued', 'kind' => 'sale']), $i ? [
                'a4' => route('invoices.print', [$i, 'format' => 'a4']),
                '80' => route('invoices.print', [$i, 'format' => 'thermal', 'width' => 80]),
                '58' => route('invoices.print', [$i, 'format' => 'thermal', 'width' => 58]),
            ] : []],
            'quotation' => [$q = $latest(Quotation::class), $one($q, 'quotations.print')],
            'purchase_order' => [$p = $latest(PurchaseOrder::class), $one($p, 'purchase-orders.print')],
            'purchase_voucher' => [$p = $latest(Purchase::class), $one($p, 'purchases.voucher')],
            'transfer_request' => [$t = $latest(TransferRequest::class), $one($t, 'transfer-requests.print')],
            'stock_transfer' => [$t = $latest(StockTransfer::class), $t ? ['a4' => route('transfers.voucher', [$t, 'issue'])] : []],
            'stock_count' => [$c = $latest(StockCount::class), $c ? ['a4' => route('stock-counts.print', [$c, 'sheet'])] : []],
            'price_list' => [$l = $latest(PriceList::class), $one($l, 'price-lists.print')],
            'voucher' => [$v = CashMovement::where('establishment_id', $est->id)->whereNotNull('voucher_number')->latest('id')->first(), $v ? [
                'a4' => route('vouchers.show', $v),
                '80' => route('vouchers.show', [$v, 'format' => 'thermal', 'width' => 80]),
                '58' => route('vouchers.show', [$v, 'format' => 'thermal', 'width' => 58]),
            ] : []],
            'deposit' => [$d = $latest(CustomerDeposit::class), $one($d, 'deposits.voucher')],
            'account_transfer' => [$t = $latest(AccountTransfer::class), $one($t, 'account-transfers.voucher')],
            'statement' => [$p = Party::where('establishment_id', $est->id)->whereNotNull('statement_token')->latest('id')->first(),
                $p ? ['a4' => route('parties.public-statement', $p->statement_token)] : []],
            'journal_entry' => [$e = $latest(JournalEntry::class), $one($e, 'accounting.entries.print')],
            'z_report' => [$s = RegisterSession::whereHas('cashRegister.branch', fn ($b) => $b->where('establishment_id', $est->id))->latest('id')->first(), $s ? [
                '80' => route('sessions.report', [$s, 'width' => 80]), '58' => route('sessions.report', [$s, 'width' => 58]),
            ] : []],
            'restaurant_bill' => [$o = $latest(RestaurantOrder::class), $o ? [
                '80' => route('restaurant.orders.bill', [$o, 'width' => 80]), '58' => route('restaurant.orders.bill', [$o, 'width' => 58]),
            ] : []],
            'advance' => [$a = $latest(EmployeeAdvance::class), $one($a, 'hr.advances.voucher')],
            'eos' => [$s = $latest(EosSettlement::class), $one($s, 'hr.eos.voucher')],
            'payslip' => [$r = $latest(PayrollRun::class), $one($r, 'hr.payroll.slips')],
            'work_order' => [$w = $latest(WorkOrder::class), $one($w, 'work-orders.print')],
            default => [null, []],
        };

        return ['label' => $m ? (string) ($m->number ?? $m->voucher_number ?? $m->name ?? '') : null, 'urls' => $urls];
    }
}
