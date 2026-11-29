<?php

namespace App\Support\Samples;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\TransferRequestItem;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * عيّنات المشتريات والمخزون في الذاكرة (لا يُحفظ منها شيء): أمر شراء، وفاتورة مشتريات، وطلب تحويل، وسند صرف مخزني، وورقة جرد.
 * المنشأة وفرعها ومواقعها حقيقية (قراءة فقط)، والمورد والأصناف والكميات تجريبية.
 */
class PurchaseSamples
{
    public static function view(string $doc, Establishment $est, User $user, string $format): View
    {
        return match ($doc) {
            'purchase_order' => self::purchaseOrder($est, $user),
            'purchase_voucher' => self::purchaseVoucher($est, $user),
            'transfer_request' => self::transferRequest($est, $user),
            'stock_transfer' => self::stockTransfer($est, $user),
            'stock_count' => self::stockCount($est, $user),
        };
    }

    /** [الاسم، الرمز، الوحدة، الكمية، التكلفة] */
    private static function lines(): array
    {
        return [
            [__('قهوة عربية فاخرة 500 غ'), 'CF-500', 'pcs', 24, 38.00],
            [__('دلّة ستانلس 1 لتر'), 'DL-100', 'pcs', 6, 72.50],
            [__('تمر سكري فاخر 1 كغ'), 'DT-001', 'box', 10, 21.75],
        ];
    }

    private static function rate(Establishment $est): float
    {
        return $est->vat_number ? 15.0 : 0.0;
    }

    private static function pid(): string
    {
        return Str::lower(Str::random(20));
    }

    private static function branch(Establishment $est): Branch
    {
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first() ?? (new Branch)->forceFill(['name' => __('الفرع الرئيسي')]);

        return $branch->setRelation('establishment', $est);
    }

    /** موقعان من مواقع المنشأة (المصدر والوجهة)، أو موقعان تجريبيان */
    private static function locations(Establishment $est, Branch $branch): array
    {
        $real = Location::whereIn('branch_id', Branch::where('establishment_id', $est->id)->select('id'))->orderBy('id')->limit(2)->get()
            ->each(fn ($l) => $l->setRelation('branch', $l->branch_id === $branch->id ? $branch : Branch::find($l->branch_id) ?? $branch));
        $from = $real->get(0) ?? (new Location)->forceFill(['name' => __('المستودع الرئيسي')])->setRelation('branch', $branch);
        $to = $real->get(1) ?? (new Location)->forceFill(['name' => __('صالة العرض')])->setRelation('branch', $branch);

        return [$from, $to];
    }

    private static function supplier(Establishment $est): Party
    {
        return (new Party)->forceFill(['name' => __('مؤسسة الريادة للتوريدات'), 'phone' => '0551234567', 'cr_number' => '1010987654',
            'vat_number' => $est->vat_number ? '300987654300003' : null]);
    }

    private static function product(string $name, string $sku, string $unit, ?Category $category = null): Product
    {
        $p = (new Product)->forceFill(['name' => $name, 'sku' => $sku, 'unit' => $unit]);
        $p->public_id = self::pid();

        return $p->setRelation('category', $category);
    }

    private static function purchaseOrder(Establishment $est, User $user): View
    {
        $branch = self::branch($est);
        [$location] = self::locations($est, $branch);
        $rate = self::rate($est);
        $items = collect(self::lines())->map(function ($l, $i) use ($rate) {
            [$name, , $unit, $qty, $cost] = $l;
            $net = round($qty * $cost, 2);
            $vat = round($net * $rate / 100, 2);

            return (new PurchaseOrderItem)->forceFill(['name' => $name, 'unit_name' => Product::unitLabel($unit), 'quantity' => $qty, 'unit_cost' => $cost,
                'vat_rate' => $rate, 'vat' => $vat, 'line_total' => round($net + $vat, 2), 'received_quantity' => 0,
                'description' => $i === 0 ? __('تحميص متوسط، تاريخ إنتاج حديث') : null]);
        });
        $subtotal = round($items->sum(fn ($i) => $i->line_total - $i->vat), 2);
        $vat = round($items->sum('vat'), 2);

        $po = (new PurchaseOrder)->forceFill([
            'number' => 'PO-2026-000045', 'status' => 'sent', 'order_date' => now()->toDateString(), 'expected_on' => now()->addDays(7)->toDateString(),
            'supplier_branch' => __('فرع الرياض'), 'supplier_reference' => 'Q-7781', 'payment_terms' => __('آجل 30 يومًا'),
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => round($subtotal + $vat, 2),
            'notes' => __('هذا أمر شراء عيّنة لمعاينة القالب.'), 'terms' => __('التسليم في مستودع الفرع خلال ساعات العمل، مع فاتورة ضريبية باسم المنشأة.'),
        ]);
        $po->public_id = self::pid();
        $po->setRelation('items', $items)->setRelation('supplier', self::supplier($est))->setRelation('branch', $branch)
            ->setRelation('location', $location)->setRelation('user', $user);

        return view('purchase-orders.a4', ['po' => $po, 'est' => $est, 'forPdf' => false, 'linkQr' => null,
            'pdfUrl' => route('purchase-orders.pdf', $po), 'backUrl' => route('purchase-orders.show', $po)]);
    }

    private static function purchaseVoucher(Establishment $est, User $user): View
    {
        $branch = self::branch($est);
        [$location] = self::locations($est, $branch);
        $rate = self::rate($est);
        $items = collect(self::lines())->map(function ($l, $i) use ($rate) {
            [$name, $sku, $unit, $qty, $cost] = $l;
            $net = round($qty * $cost, 2);
            $vat = round($net * $rate / 100, 2);

            return (new PurchaseItem)->forceFill(['unit_name' => Product::unitLabel($unit), 'quantity' => $qty, 'unit_cost' => $cost, 'vat_rate' => $rate,
                'vat' => $vat, 'line_total' => round($net + $vat, 2), 'batch_no' => $i === 2 ? 'B-2611' : null,
                'expires_on' => $i === 2 ? now()->addYear()->toDateString() : null])
                ->setRelation('product', self::product($name, $sku, $unit));
        });
        $subtotal = round($items->sum(fn ($i) => $i->line_total - $i->vat), 2);
        $vat = round($items->sum('vat'), 2);
        $total = round($subtotal + $vat, 2);
        $paid = round($total / 2, 2);

        $movement = (new CashMovement)->forceFill(['method' => 'transfer', 'amount' => $paid, 'reference' => 'TRX-55120'])
            ->setRelation('financialAccount', (new FinancialAccount)->forceFill(['name' => __('حساب البنك الرئيسي')]));

        $p = (new Purchase)->forceFill([
            'number' => 'PUR-2026-000078', 'kind' => 'purchase', 'purchase_date' => now()->toDateString(), 'supplier_invoice_number' => 'INV-88412',
            'subtotal' => $subtotal, 'discount' => 0, 'vat' => $vat, 'total' => $total, 'paid' => $paid,
            'notes' => __('هذه فاتورة مشتريات عيّنة لمعاينة القالب.'),
        ]);
        $p->public_id = self::pid();
        $p->setRelation('items', $items)->setRelation('supplier', self::supplier($est))->setRelation('location', $location)
            ->setRelation('branch', $branch)->setRelation('user', $user)->setRelation('original', null)->setRelation('movements', collect([$movement]));

        return view('purchase-voucher', ['p' => $p, 'est' => $est]);
    }

    private static function transferRequest(Establishment $est, User $user): View
    {
        $branch = self::branch($est);
        [$from, $to] = self::locations($est, $branch);
        $src = [];
        $items = collect(self::lines())->map(function ($l, $i) use (&$src) {
            [$name, $sku, $unit, $qty] = $l;
            $product = self::product($name, $sku, $unit);
            $product->id = -($i + 1); // مفتاح للمتوفر بالمصدر فقط، لا يُحفظ
            $src[$product->id] = $i === 1 ? 2 : $qty * 3;

            return (new TransferRequestItem)->forceFill(['product_id' => $product->id, 'quantity' => $i === 1 ? 4 : round($qty / 2),
                'sent_quantity' => null, 'note' => $i === 0 ? __('للعرض في الصالة') : null])->setRelation('product', $product);
        });

        $req = (new TransferRequest)->forceFill([
            'number' => 'TR-2026-000031', 'status' => 'pending', 'priority' => 'urgent', 'needed_by' => now()->addDays(2)->toDateString(),
            'notes' => __('هذا طلب تحويل عيّنة لمعاينة القالب.'), 'review_note' => null,
        ]);
        $req->public_id = self::pid();
        $req->created_at = now();
        $req->setRelation('items', $items)->setRelation('fromLocation', $from)->setRelation('toLocation', $to)
            ->setRelation('requester', $user)->setRelation('reviewer', null)->setRelation('transfer', null);

        return view('transfer-requests.a4', [
            'req' => $req, 'est' => $est, 'forPdf' => false, 'src' => collect($src), 'got' => collect(), 'receivedBy' => null,
            'transfer' => null, 'reasons' => StockTransfer::REJECT_REASONS,
            'qr' => Barcode::qrDataUri(route('transfer-requests.show', $req), 150), 'code' => Barcode::code128DataUri($req->number, 40),
            'pdfUrl' => route('transfer-requests.pdf', $req), 'backUrl' => route('transfer-requests.show', $req),
        ]);
    }

    private static function stockTransfer(Establishment $est, User $user): View
    {
        $branch = self::branch($est);
        [$from, $to] = self::locations($est, $branch);
        $items = collect(self::lines())->map(fn ($l, $i) => ['product_id' => 0, 'name' => $l[0], 'sku' => $l[1], 'unit' => $l[2],
            'quantity' => $i === 1 ? 2 : round($l[3] / 2), 'cost' => $l[4]])->all();

        $t = (new StockTransfer)->forceFill(['number' => 'TRF-2026-000052', 'status' => 'sent', 'receipt_number' => null,
            'items' => $items, 'notes' => __('هذا سند صرف عيّنة لمعاينة القالب.'), 'receive_notes' => null]);
        $t->public_id = self::pid();
        $t->created_at = now();
        $t->setRelation('fromLocation', $from)->setRelation('toLocation', $to)->setRelation('creator', $user)->setRelation('receiver', null);

        return view('transfers-voucher', ['t' => $t, 'type' => 'issue', 'est' => $est]);
    }

    private static function stockCount(Establishment $est, User $user): View
    {
        $branch = self::branch($est);
        [$location] = self::locations($est, $branch);
        $drinks = (new Category)->forceFill(['name' => __('المشروبات')]);
        $food = (new Category)->forceFill(['name' => __('التمور')]);
        $tools = (new Category)->forceFill(['name' => __('الأدوات')]);
        $cats = [$drinks, $tools, $food];
        /** @var Collection $items */
        $items = collect(self::lines())->map(fn ($l, $i) => (new StockCountItem)->forceFill(['system_quantity' => $l[3], 'counted_quantity' => null,
            'variance' => null, 'unit_cost' => $l[4], 'note' => null])->setRelation('product', self::product($l[0], $l[1], $l[2], $cats[$i])));

        $c = (new StockCount)->forceFill(['number' => 'SC-2026-000012', 'status' => 'open', 'scope' => 'location', 'blind' => false,
            'notes' => __('هذه ورقة جرد عيّنة لمعاينة القالب.')]);
        $c->public_id = self::pid();
        $c->created_at = now();
        $c->setRelation('items', $items)->setRelation('location', $location)->setRelation('branch', $branch)->setRelation('category', null)
            ->setRelation('creator', $user)->setRelation('approver', null);

        return view('stock-count-print', ['c' => $c, 'type' => 'sheet', 'est' => $est, 'summary' => $c->summary(), 'showSystem' => true]);
    }
}
