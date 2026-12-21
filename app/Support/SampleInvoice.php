<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * فاتورة عيّنة في الذاكرة (لا تُحفظ) لمعاينة قوالب الطباعة قبل أول بيع: بيانات المنشأة وفرعها الحقيقية،
 * ومشترٍ وأصناف ودفعات تجريبية تُظهر كل حقل في القالب (الخصم، والاسم الإنجليزي، ورمز الصنف، والضمان، والملاحظات، ونقاط الولاء).
 */
class SampleInvoice
{
    public static function make(Establishment $est, User $user, string $format): Invoice
    {
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first() ?? (new Branch)->forceFill(['name' => __('الفرع الرئيسي')]);
        $register = $branch->exists ? CashRegister::where('branch_id', $branch->id)->orderBy('id')->first() : null;
        $standard = $format === 'a4';
        $taxed = (bool) $est->vat_number;
        $rate = $taxed ? 15.0 : 0.0;

        $lines = [
            [__('قهوة عربية فاخرة 500 غ'), 'Premium Arabic Coffee 500g', 'CF-500', 2, 57.50, 0, 12],
            [__('دلّة ستانلس 1 لتر'), 'Stainless Dallah 1L', 'DL-100', 1, 115.00, 11.50, 0],
            [__('تمر سكري فاخر 1 كغ'), 'Sukkari Dates 1kg', 'DT-001', 3, 34.50, 0, 0],
        ];
        $items = collect($lines)->map(function ($l, $i) use ($rate) {
            [$name, $nameEn, $sku, $qty, $price, $discount, $warranty] = $l;
            $total = round($qty * $price - $discount, 2);
            $vat = round($total * $rate / (100 + $rate), 2);
            $item = (new InvoiceItem)->forceFill(['name' => $name, 'quantity' => $qty, 'unit_price' => $price, 'discount' => $discount, 'line_total' => $total,
                'vat' => $vat, 'vat_rate' => $rate, 'tax_category' => $rate > 0 ? 'S' : null, 'warranty_months' => $warranty, 'warranty_ends_on' => $warranty ? now()->addMonths($warranty)->toDateString() : null,
                'description' => $i === 0 ? __('محمصة طازجة، تحميص متوسط') : null]);
            $item->setRelation('product', (new Product)->forceFill(['name_en' => $nameEn, 'sku' => $sku]));
            $item->setRelation('warrantyAgent', null);

            return $item;
        });
        $total = round($items->sum('line_total'), 2);
        $vat = round($items->sum('vat'), 2);

        $party = (new Party)->forceFill(['name' => __('شركة الأفق التجارية'), 'phone' => '0501234567', 'cr_number' => '1010123456', 'vat_number' => $standard && $taxed ? '310123456700003' : null]);
        $party->setRelation('addresses', collect([(new PartyAddress)->forceFill(['building' => '2451', 'street' => __('طريق الملك فهد'), 'district' => __('العليا'), 'city' => __('الرياض'), 'postal_code' => '12211', 'is_default' => true])]));

        $payments = collect([
            (new InvoicePayment)->forceFill(['method' => 'card', 'amount' => round($total - 100, 2)]),
            (new InvoicePayment)->forceFill(['method' => 'cash', 'amount' => 100]),
        ])->each(fn ($p) => $p->setRelation('terminal', null)->setRelation('financialAccount', null)->setRelation('giftCard', null));

        $invoice = (new Invoice)->forceFill([
            'number' => 'INV-2026-000123', 'type' => $standard && $taxed ? 'standard' : 'simplified', 'kind' => 'sale', 'status' => 'issued',
            'payment_status' => 'paid', 'subtotal' => round($total - $vat, 2), 'vat' => $vat, 'total' => $total, 'paid' => $total,
            'discount' => $items->sum('discount'), 'change_due' => 0, 'buyer_name' => $party->name, 'buyer_vat_number' => $party->vat_number,
            'notes' => __('هذه فاتورة عيّنة لمعاينة القالب.'),
        ]);
        $invoice->issued_at = now();
        $invoice->public_token = Str::random(40);
        $invoice->setRelation('establishment', $est)->setRelation('branch', $branch)->setRelation('cashRegister', $register)
            ->setRelation('user', $user)->setRelation('party', $party)->setRelation('items', $items)->setRelation('payments', $payments)
            ->setRelation('originalInvoice', null)->setRelation('depositUses', collect())->setRelation('quotation', null);
        $invoice->zatca_qr = $taxed ? ZatcaQr::encode($est->name, (string) $est->vat_number, now()->utc()->format('Y-m-d\TH:i:s\Z'),
            number_format($total, 2, '.', ''), number_format($vat, 2, '.', '')) : null;

        return $invoice;
    }

    /** نقاط ولاء تجريبية لتظهر في المعاينة */
    public const LOYALTY = ['earned' => 24, 'used' => 0, 'balance' => 340];
}
