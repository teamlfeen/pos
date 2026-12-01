<?php

namespace App\Support\Samples;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Location;
use App\Models\Party;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\ReleaseSlip;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Support\Barcode;
use App\Support\InvoiceTerms;
use App\Support\StoreDomain;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * عيّنات المبيعات في الذاكرة (لا يُحفظ منها شيء ولا تُسجَّل طباعة): عرض السعر، وورقة الفسح، وحساب الطاولة، وكشف قائمة الأسعار.
 * بيانات المنشأة وفرعها الأول حقيقية، والعميل والأصناف والمبالغ تجريبية.
 */
class SalesSamples
{
    public static function view(string $doc, Establishment $est, User $user, string $format): View
    {
        return match ($doc) {
            'quotation' => self::quotation($est, $user),
            'release_slip' => self::releaseSlip($est, $user, $format),
            'delivery_receipt' => self::deliveryReceipt($est, $user, $format),
            'restaurant_bill' => self::restaurantBill($est, $user, $format),
            'price_list' => self::priceList($est),
        };
    }

    private static function branch(Establishment $est): Branch
    {
        return Branch::where('establishment_id', $est->id)->orderBy('id')->first() ?? (new Branch)->forceFill(['name' => __('الفرع الرئيسي')]);
    }

    private static function rate(Establishment $est): float
    {
        return $est->vat_number ? 15.0 : 0.0;
    }

    private static function party(Establishment $est): Party
    {
        return (new Party)->forceFill(['name' => __('شركة الأفق التجارية'), 'phone' => '0501234567', 'cr_number' => '1010123456',
            'vat_number' => $est->vat_number ? '310123456700003' : null,
            'address' => ['street' => __('طريق الملك فهد'), 'district' => __('العليا'), 'city' => __('الرياض')]])
            ->setRelation('addresses', collect());
    }

    /** [الاسم، الرمز، الكمية، السعر شامل الضريبة، الخصم، الوحدة] */
    private static function lines(): array
    {
        return [
            [__('قهوة عربية فاخرة 500 غ'), 'CF-500', 2, 57.50, 0, __('حبة')],
            [__('دلّة ستانلس 1 لتر'), 'DL-100', 1, 115.00, 11.50, __('حبة')],
            [__('تمر سكري فاخر 1 كغ'), 'DT-001', 3, 34.50, 0, __('علبة')],
        ];
    }

    private static function sampleUrl(string $doc): string
    {
        return route('print-templates.index', ['doc' => $doc]);
    }

    // ───────────────────────── عرض السعر ─────────────────────────

    private static function quotation(Establishment $est, User $user): View
    {
        $rate = self::rate($est);
        $items = collect(self::lines())->map(function ($l, $i) use ($rate) {
            [$name, $sku, $qty, $price, $discount] = $l;
            $total = round($qty * $price - $discount, 2);
            $vat = round($total * $rate / (100 + $rate), 2);
            $item = (new QuotationItem)->forceFill(['name' => $name, 'quantity' => $qty, 'delivered_quantity' => 0, 'unit_price' => $price, 'list_price' => $price,
                'discount' => $discount, 'promotion_discount' => 0, 'promotion_name' => null, 'vat_rate' => $rate, 'vat' => $vat,
                'net' => round($total - $vat, 2), 'line_total' => $total, 'product_unit_id' => null, 'unit_name' => null,
                'description' => $i === 0 ? __('محمصة طازجة، تحميص متوسط') : null]);

            return $item->setRelation('product', (new Product)->forceFill(['sku' => $sku, 'public_id' => Str::lower(Str::random(20))]));
        });
        $total = round($items->sum('line_total'), 2);
        $vat = round($items->sum('vat'), 2);
        $tz = config('app.display_timezone');

        $q = (new Quotation)->forceFill([
            'number' => 'QT-2026-000045', 'order_number' => null, 'status' => 'sent', 'issued_on' => now($tz)->toDateString(),
            'valid_until' => now($tz)->addDays(14)->toDateString(), 'delivery_on' => now($tz)->addDays(7)->toDateString(),
            'customer_ref' => 'PO-7781', 'delivery_address' => __('الرياض، حي العليا، طريق الملك فهد'),
            'payment_terms' => 'advance', 'advance_percent' => 50, 'payment_days' => null,
            'subtotal' => round($total - $vat, 2), 'discount' => $items->sum('discount'), 'vat' => $vat, 'total' => $total,
            'buyer_name' => null, 'buyer_phone' => null, 'accepted_at' => null,
            'notes' => __('هذا عرض سعر عيّنة لمعاينة القالب.'), 'terms' => __('الأسعار شاملة ضريبة القيمة المضافة، والتوصيل داخل الرياض مجاني.'),
        ]);
        $q->public_token = Str::random(40);
        $q->public_id = Str::lower(Str::random(20));
        $q->setRelation('items', $items)->setRelation('party', self::party($est))->setRelation('branch', self::branch($est))
            ->setRelation('establishment', $est)->setRelation('user', $user)->setRelation('salesperson', null)->setRelation('deposits', collect());
        $url = StoreDomain::route('quotations.public', $q->public_token);

        return view('quotations.a4', [
            'q' => $q, 'est' => $est, 'title' => __('عرض سعر'), 'titleEn' => 'Quotation', 'publicUrl' => $url,
            'linkQr' => Barcode::qrDataUri($url, 160), 'barcode' => Barcode::code128DataUri($q->displayNumber(), 40),
            'deposit' => 0.0, 'forPdf' => false, 'pdfUrl' => '#', 'backUrl' => self::sampleUrl('quotation'),
        ]);
    }

    // ───────────────────────── ورقة الفسح ─────────────────────────

    private static function releaseSlip(Establishment $est, User $user, string $format): View
    {
        $branch = self::branch($est);
        $location = (new Location)->forceFill(['name' => __('المستودع الرئيسي'), 'type' => 'warehouse'])->setRelation('branch', $branch);
        $items = collect(self::lines())->map(function ($l, $i) {
            [$name, $sku, $qty, , , $unit] = $l;
            $item = (new InvoiceItem)->forceFill(['name' => $name, 'quantity' => $qty, 'unit_name' => $unit, 'serials' => $i === 1 ? ['SN-24A7731'] : null]);
            $item->setRelation('product', (new Product)->forceFill(['sku' => $sku, 'public_id' => Str::lower(Str::random(20))]));

            return ['item' => $item, 'quantity' => (float) $qty];
        });
        $slip = (new ReleaseSlip)->forceFill(['number' => 'RS-2026-000017', 'prints' => 1, 'first_printed_at' => now(), 'last_printed_at' => now()]);

        $invoice = (new Invoice)->forceFill(['number' => 'INV-2026-000123', 'kind' => 'sale', 'status' => 'issued', 'buyer_name' => __('شركة الأفق التجارية')]);
        $invoice->issued_at = now();
        $invoice->public_id = Str::lower(Str::random(20));
        $invoice->setRelation('establishment', $est)->setRelation('branch', $branch)->setRelation('party', self::party($est))
            ->setRelation('user', $user)->setRelation('cashRegister', null);

        return view('invoices.release-slip', [
            'invoice' => $invoice, 'est' => $est,
            'slips' => collect([['location' => $location, 'items' => $items, 'slip' => $slip]]),
            'format' => $format === 'a4' ? 'a4' : 'thermal', 'width' => $format === 'a4' ? 80 : (int) $format,
            'barcode' => Barcode::code128DataUri($invoice->number, 40), 'backUrl' => self::sampleUrl('release_slip'),
        ]);
    }

    /** سند استلام العميل (TAS-2757): غير موقّع، بالأرقام التسلسلية والضمان */
    private static function deliveryReceipt(Establishment $est, User $user, string $format): View
    {
        $items = collect(self::lines())->map(function ($l, $i) {
            [$name, $sku, $qty, , , $unit] = $l;
            $item = (new InvoiceItem)->forceFill(['name' => $name, 'quantity' => $qty, 'unit_name' => $unit, 'serials' => $i === 1 ? ['SN-24A7731'] : null,
                'warranty_months' => $i === 1 ? 24 : 0, 'warranty_by' => 'agent', 'warranty_ends_on' => now()->addYears(2)]);

            return $item->setRelation('product', (new Product)->forceFill(['sku' => $sku]));
        });
        $invoice = (new Invoice)->forceFill(['number' => 'INV-2026-000123', 'kind' => 'sale', 'status' => 'issued', 'buyer_name' => __('شركة الأفق التجارية')]);
        $invoice->issued_at = now();
        $invoice->setRelation('establishment', $est)->setRelation('branch', self::branch($est))->setRelation('party', self::party($est))
            ->setRelation('user', $user)->setRelation('cashRegister', null)->setRelation('items', $items);
        $receipt = (new \App\Models\DeliveryReceipt)->forceFill(['number' => 'DLV-2026-000041', 'reason' => 'amount', 'prints' => 1, 'last_printed_at' => now()]);

        return view('invoices.receipt', \App\Http\Controllers\DeliveryReceiptController::printData($invoice, $receipt, $format, $format === 'a4' ? 80 : (int) $format)
            + ['backUrl' => self::sampleUrl('delivery_receipt')]);
    }

    // ───────────────────────── حساب الطاولة ─────────────────────────

    private static function restaurantBill(Establishment $est, User $user, string $format): View
    {
        $rate = self::rate($est);
        $rows = [
            [__('قهوة عربية فاخرة 500 غ'), 2, 57.50, 0, null, [['id' => 0, 'group' => __('الحجم'), 'name' => __('كبير'), 'price' => 0]]],
            [__('دلّة ستانلس 1 لتر'), 1, 115.00, 11.50, __('عرض الافتتاح'), null],
            [__('تمر سكري فاخر 1 كغ'), 3, 34.50, 0, null, null],
        ];
        $lines = array_map(function ($r) use ($rate) {
            [$name, $qty, $price, $discount, $promo, $mods] = $r;
            $total = round($qty * $price - $discount, 2);
            $vat = round($total * $rate / (100 + $rate), 2);

            return ['name' => $name, 'unit_name' => __('حبة'), 'modifiers' => $mods, 'quantity' => $qty, 'list_price' => $price,
                'discount' => $discount, 'promotion_name' => $promo, 'line_total' => $total, 'vat' => $vat, 'net' => round($total - $vat, 2)];
        }, $rows);
        $total = round(array_sum(array_column($lines, 'line_total')), 2);

        $order = (new RestaurantOrder)->forceFill(['number' => 27, 'service' => 'dine_in', 'guests' => 4, 'status' => 'open', 'paid' => 0, 'total' => $total, 'delivery' => null]);
        $order->public_id = Str::lower(Str::random(20));
        $order->setRelation('diningTable', (new DiningTable)->forceFill(['name' => __('طاولة 5')]))->setRelation('party', null)
            ->setRelation('branch', self::branch($est))->setRelation('user', $user);

        return view('restaurant.bill', [
            'order' => $order, 'est' => $est, 'lines' => $lines, 'total' => $total,
            'net' => round(array_sum(array_column($lines, 'net')), 2), 'vat' => round(array_sum(array_column($lines, 'vat')), 2),
            'saving' => round(array_sum(array_column($lines, 'discount')), 2),
            'terms' => InvoiceTerms::forPrint($est), 'width' => (int) $format,
        ]);
    }

    // ───────────────────────── قائمة الأسعار ─────────────────────────

    private static function priceList(Establishment $est): View
    {
        $list = (new PriceList)->forceFill(['name' => __('أسعار الجملة'), 'code' => 'WHOLESALE', 'with_promotions' => false, 'is_active' => true,
            'ends_on' => now()->addMonths(3)->toDateString(), 'notes' => __('هذه قائمة أسعار عيّنة لمعاينة القالب.')]);
        $list->public_id = Str::lower(Str::random(20));
        $line = fn ($cat, $sku, $name, $unit, $min, $retail, $price) => ['sku' => $sku, 'name' => $name, 'category' => $cat, 'unit' => $unit,
            'min' => (float) $min, 'retail' => $retail, 'price' => $price, 'pct' => round(($price - $retail) / $retail * 100, 1)];
        $coffee = __('القهوة والشاي');
        $dates = __('التمور');

        return view('price-lists.print', [
            'list' => $list, 'est' => $est, 'party' => self::party($est), 'pdfUrl' => '#', 'backUrl' => self::sampleUrl('price_list'),
            'lines' => [
                $line($coffee, 'CF-500', __('قهوة عربية فاخرة 500 غ'), __('حبة'), 1, 57.50, 51.75),
                $line($coffee, 'CF-500', __('قهوة عربية فاخرة 500 غ'), __('حبة'), 10, 57.50, 48.88),
                $line($coffee, 'DL-100', __('دلّة ستانلس 1 لتر'), __('حبة'), 1, 115.00, 103.50),
                $line($dates, 'DT-001', __('تمر سكري فاخر 1 كغ'), __('علبة'), 1, 34.50, 31.05),
                $line($dates, 'DT-001', __('تمر سكري فاخر 1 كغ'), __('كرتون (12)'), 1, 414.00, 360.00),
            ],
        ]);
    }
}
