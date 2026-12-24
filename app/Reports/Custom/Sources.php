<?php

namespace App\Reports\Custom;

use App\Models\CashMovement;
use App\Models\OnlineOrder;
use App\Platform\PosControls;
use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * مصادر التقارير المخصصة (TAS-3128): لكل مصدر استعلام أساسي محصور بالمنشأة والفروع والفترة، وأبعاد (أعمدة نصية تُجمَّع عليها)
 * ومقاييس (أرقام تُجمع أو يؤخذ متوسطها). المستخدم يختار من هذه القوائم فقط، ولا يصل SQL حر إلى الاستعلام.
 * التعبيرات تعمل على MySQL وSQLite معًا (SUBSTR للتاريخ بدل الدوال الخاصة بكل محرك).
 */
final class Sources
{
    /** طرق التجميع للمقاييس */
    public const AGGS = ['sum' => 'المجموع', 'avg' => 'المتوسط', 'min' => 'الأدنى', 'max' => 'الأعلى'];

    /** الفلاتر الثابتة الممكنة في التعريف (تُطبَّق على المصادر التي تدعمها) */
    public const FILTERS = ['branch' => 'الفرع', 'category' => 'التصنيف', 'cashier' => 'المستخدم', 'party' => 'العميل أو المورد'];

    private const METHODS = ['cash' => 'نقد', 'card' => 'شبكة', 'transfer' => 'تحويل بنكي', 'wallet' => 'محفظة', 'bnpl' => 'تقسيط', 'credit' => 'آجل', 'cheque' => 'شيك'];

    /**
     * key => [label, permission, filters, dims, measures]
     * dim: [label, sql, type, labels?]، measure: [label, sql للسطر الواحد, type, count?]
     */
    public static function all(): array
    {
        $s = ReportContext::sign();
        $p = "(CASE WHEN purchases.kind = 'return' THEN -1 ELSE 1 END)";
        $day = fn ($col) => "SUBSTR($col, 1, 10)";
        $month = fn ($col) => "SUBSTR($col, 1, 7)";

        return [
            'sales_lines' => [
                'label' => 'المبيعات بالأسطر', 'permission' => 'reports-sales', 'filters' => ['branch', 'category', 'cashier', 'party'],
                'dims' => [
                    'product' => ['الصنف', 'COALESCE(products.name, invoice_items.name)', 'text'],
                    'sku' => ['رمز الصنف', 'products.sku', 'code'],
                    'category' => ['التصنيف', 'categories.name', 'text'],
                    'brand' => ['العلامة التجارية', 'brands.name', 'text'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'cashier' => ['الكاشير', 'users.name', 'text'],
                    'customer' => ['العميل', 'parties.name', 'text'],
                    'register' => ['الصندوق', 'cash_registers.name', 'text'],
                    'day' => ['اليوم', $day('invoices.issued_at'), 'date'],
                    'month' => ['الشهر', $month('invoices.issued_at'), 'code'],
                    'number' => ['رقم الفاتورة', 'invoices.number', 'code'],
                    'kind' => ['نوع المستند', 'invoices.kind', 'text', ['sale' => 'فاتورة بيع', 'credit_note' => 'مرتجع']],
                ],
                'measures' => [
                    'qty' => ['الكمية', "$s * invoice_items.quantity * invoice_items.unit_factor", 'qty'],
                    'net' => ['صافي المبيعات', "$s * (invoice_items.line_total - invoice_items.vat)", 'money'],
                    'vat' => ['الضريبة', "$s * invoice_items.vat", 'money'],
                    'total' => ['الإجمالي شامل الضريبة', "$s * invoice_items.line_total", 'money'],
                    'discount' => ['الخصم', "$s * invoice_items.discount", 'money'],
                    'cost' => ['التكلفة', "$s * invoice_items.quantity * invoice_items.unit_cost", 'money'],
                    'profit' => ['الربح', "$s * (invoice_items.line_total - invoice_items.vat - invoice_items.quantity * invoice_items.unit_cost)", 'money'],
                    'lines' => ['عدد الأسطر', 'COUNT(*)', 'int', true],
                    'invoices' => ['عدد الفواتير', 'COUNT(DISTINCT invoices.id)', 'int', true],
                ],
            ],
            'invoices' => [
                'label' => 'الفواتير', 'permission' => 'reports-sales', 'filters' => ['branch', 'cashier', 'party'],
                'dims' => [
                    'number' => ['رقم الفاتورة', 'invoices.number', 'code'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'cashier' => ['الكاشير', 'users.name', 'text'],
                    'customer' => ['العميل', 'parties.name', 'text'],
                    'register' => ['الصندوق', 'cash_registers.name', 'text'],
                    'day' => ['اليوم', $day('invoices.issued_at'), 'date'],
                    'month' => ['الشهر', $month('invoices.issued_at'), 'code'],
                    'type' => ['نوع الفاتورة', 'invoices.type', 'text', ['simplified' => 'مبسطة (أفراد)', 'standard' => 'ضريبية (شركات)']],
                    'kind' => ['نوع المستند', 'invoices.kind', 'text', ['sale' => 'فاتورة بيع', 'credit_note' => 'مرتجع']],
                    'payment_status' => ['حالة السداد', 'invoices.payment_status', 'text', ['paid' => 'مدفوعة', 'partial' => 'مدفوعة جزئيًا', 'unpaid' => 'غير مدفوعة']],
                ],
                'measures' => [
                    'subtotal' => ['قبل الضريبة', "$s * invoices.subtotal", 'money'],
                    'discount' => ['الخصم', "$s * invoices.discount", 'money'],
                    'vat' => ['الضريبة', "$s * invoices.vat", 'money'],
                    'total' => ['الإجمالي', "$s * invoices.total", 'money'],
                    'count' => ['عدد الفواتير', 'COUNT(*)', 'int', true],
                    'customers' => ['عدد العملاء', 'COUNT(DISTINCT invoices.party_id)', 'int', true],
                ],
            ],
            'purchases' => [
                'label' => 'المشتريات', 'permission' => 'reports-purchases', 'filters' => ['branch', 'category', 'cashier', 'party'],
                'dims' => [
                    'supplier' => ['المورد', 'parties.name', 'text'],
                    'product' => ['الصنف', 'products.name', 'text'],
                    'sku' => ['رمز الصنف', 'products.sku', 'code'],
                    'category' => ['التصنيف', 'categories.name', 'text'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'user' => ['المستخدم', 'users.name', 'text'],
                    'day' => ['اليوم', $day('purchases.purchase_date'), 'date'],
                    'month' => ['الشهر', $month('purchases.purchase_date'), 'code'],
                    'number' => ['رقم الفاتورة', 'purchases.number', 'code'],
                    'kind' => ['نوع المستند', 'purchases.kind', 'text', ['purchase' => 'فاتورة شراء', 'return' => 'مرتجع']],
                ],
                'measures' => [
                    'qty' => ['الكمية', "$p * purchase_items.quantity", 'qty'],
                    'net' => ['قبل الضريبة', "$p * (purchase_items.line_total - purchase_items.vat)", 'money'],
                    'vat' => ['الضريبة', "$p * purchase_items.vat", 'money'],
                    'total' => ['الإجمالي', "$p * purchase_items.line_total", 'money'],
                    'unit_cost' => ['تكلفة الوحدة', 'purchase_items.unit_cost', 'money'],
                    'count' => ['عدد الفواتير', 'COUNT(DISTINCT purchases.id)', 'int', true],
                ],
            ],
            'stock' => [
                'label' => 'المخزون الحالي', 'permission' => 'reports-stock', 'filters' => ['branch', 'category'], 'range' => false,
                'dims' => [
                    'product' => ['الصنف', 'products.name', 'text'],
                    'sku' => ['رمز الصنف', 'products.sku', 'code'],
                    'category' => ['التصنيف', 'categories.name', 'text'],
                    'brand' => ['العلامة التجارية', 'brands.name', 'text'],
                    'location' => ['الموقع', 'locations.name', 'text'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                ],
                'measures' => [
                    'qty' => ['الكمية', 'stock_levels.quantity', 'qty'],
                    'value' => ['القيمة بالتكلفة', 'stock_levels.quantity * products.cost', 'money'],
                    'retail' => ['القيمة بسعر البيع', 'stock_levels.quantity * products.price', 'money'],
                    'reorder' => ['حد إعادة الطلب', 'stock_levels.reorder_level', 'qty'],
                    'count' => ['عدد الأصناف', 'COUNT(DISTINCT stock_levels.product_id)', 'int', true],
                ],
            ],
            'cash' => [
                'label' => 'حركات الصندوق', 'permission' => 'reports-finance', 'filters' => ['branch', 'cashier', 'party'],
                'dims' => [
                    'category' => ['نوع الحركة', 'cash_movements.category', 'text', CashMovement::CATEGORIES],
                    'method' => ['طريقة الدفع', 'cash_movements.method', 'text', self::METHODS],
                    'direction' => ['الاتجاه', 'cash_movements.direction', 'text', ['in' => 'قبض', 'out' => 'صرف']],
                    'account' => ['الحساب', 'financial_accounts.name', 'text'],
                    'register' => ['الصندوق', 'cash_registers.name', 'text'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'user' => ['المستخدم', 'users.name', 'text'],
                    'party' => ['العميل أو المورد', 'parties.name', 'text'],
                    'day' => ['اليوم', $day('cash_movements.created_at'), 'date'],
                    'month' => ['الشهر', $month('cash_movements.created_at'), 'code'],
                    'reference' => ['المرجع', 'cash_movements.reference', 'code'],
                ],
                'measures' => [
                    'in' => ['المقبوض', "(CASE WHEN cash_movements.direction = 'in' THEN cash_movements.amount ELSE 0 END)", 'money'],
                    'out' => ['المصروف', "(CASE WHEN cash_movements.direction = 'out' THEN cash_movements.amount ELSE 0 END)", 'money'],
                    'net' => ['الصافي', "(CASE WHEN cash_movements.direction = 'in' THEN cash_movements.amount ELSE -cash_movements.amount END)", 'money'],
                    'count' => ['عدد الحركات', 'COUNT(*)', 'int', true],
                ],
            ],
            'customers' => [
                'label' => 'العملاء', 'permission' => 'reports-parties', 'filters' => ['branch', 'cashier'],
                'dims' => [
                    'customer' => ['العميل', 'parties.name', 'text'],
                    'phone' => ['الجوال', 'parties.phone', 'code'],
                    'code' => ['رمز العميل', 'parties.code', 'code'],
                    'kind' => ['النوع', 'parties.kind', 'text', ['individual' => 'فرد', 'company' => 'منشأة']],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'month' => ['الشهر', $month('invoices.issued_at'), 'code'],
                ],
                'measures' => [
                    'total' => ['المشتريات', "$s * invoices.total", 'money'],
                    'invoices' => ['عدد الفواتير', 'COUNT(DISTINCT invoices.id)', 'int', true],
                ],
            ],
            'orders' => [
                'label' => 'الطلبات الإلكترونية', 'permission' => 'reports-sales', 'filters' => ['branch', 'party'],
                'dims' => [
                    'number' => ['رقم الطلب', 'online_orders.number', 'code'],
                    'status' => ['الحالة', 'online_orders.status', 'text', OnlineOrder::STATUSES],
                    'fulfilment' => ['الاستلام', 'online_orders.fulfilment', 'text', ['pickup' => 'استلام', 'delivery' => 'توصيل']],
                    'store' => ['المتجر', 'online_stores.name', 'text'],
                    'branch' => ['الفرع', 'branches.name', 'text'],
                    'customer' => ['العميل', 'online_orders.customer_name', 'text'],
                    'day' => ['اليوم', $day('online_orders.created_at'), 'date'],
                    'month' => ['الشهر', $month('online_orders.created_at'), 'code'],
                ],
                'measures' => [
                    'subtotal' => ['الأصناف', 'online_orders.subtotal', 'money'],
                    'delivery_fee' => ['رسوم التوصيل', 'online_orders.delivery_fee', 'money'],
                    'total' => ['الإجمالي', 'online_orders.total', 'money'],
                    'count' => ['عدد الطلبات', 'COUNT(*)', 'int', true],
                ],
            ],
        ];
    }

    /** «انسخ تقريرًا أساسيًا وعدّله»: مفتاح التقرير الأساسي ← إعدادات البداية */
    public const PRESETS = [
        'sales-summary' => ['source' => 'invoices', 'columns' => ['d.day', 'm.count', 'm.subtotal.sum', 'm.vat.sum', 'm.total.sum'], 'sort' => ['column' => 'd.day', 'dir' => 'asc'], 'chart' => 'line'],
        'sales-by-product' => ['source' => 'sales_lines', 'columns' => ['d.product', 'm.qty.sum', 'm.net.sum', 'm.profit.sum'], 'sort' => ['column' => 'm.net.sum', 'dir' => 'desc']],
        'sales-by-category' => ['source' => 'sales_lines', 'columns' => ['d.category', 'm.qty.sum', 'm.net.sum', 'm.profit.sum'], 'sort' => ['column' => 'm.net.sum', 'dir' => 'desc'], 'chart' => 'bar'],
        'sales-by-brand' => ['source' => 'sales_lines', 'columns' => ['d.brand', 'm.qty.sum', 'm.net.sum', 'm.profit.sum'], 'sort' => ['column' => 'm.net.sum', 'dir' => 'desc']],
        'sales-by-branch' => ['source' => 'invoices', 'columns' => ['d.branch', 'm.count', 'm.total.sum', 'm.total.avg'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc'], 'chart' => 'bar'],
        'sales-by-cashier' => ['source' => 'invoices', 'columns' => ['d.cashier', 'm.count', 'm.total.sum', 'm.total.avg'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc']],
        'sales-by-register' => ['source' => 'invoices', 'columns' => ['d.register', 'm.count', 'm.total.sum'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc']],
        'sales-by-customer' => ['source' => 'customers', 'columns' => ['d.customer', 'd.phone', 'm.invoices', 'm.total.sum'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc']],
        'purchases-by-supplier' => ['source' => 'purchases', 'columns' => ['d.supplier', 'm.count', 'm.net.sum', 'm.vat.sum', 'm.total.sum'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc']],
        'purchases-by-product' => ['source' => 'purchases', 'columns' => ['d.product', 'm.qty.sum', 'm.unit_cost.avg', 'm.total.sum'], 'sort' => ['column' => 'm.total.sum', 'dir' => 'desc']],
        'stock-valuation' => ['source' => 'stock', 'columns' => ['d.product', 'd.sku', 'm.qty.sum', 'm.value.sum', 'm.retail.sum'], 'sort' => ['column' => 'm.value.sum', 'dir' => 'desc']],
        'online-orders' => ['source' => 'orders', 'columns' => ['d.status', 'm.count', 'm.total.sum'], 'sort' => ['column' => 'm.count', 'dir' => 'desc'], 'chart' => 'pie'],
        'expenses' => ['source' => 'cash', 'columns' => ['d.category', 'm.in.sum', 'm.out.sum', 'm.net.sum'], 'sort' => ['column' => 'm.out.sum', 'dir' => 'desc']],
    ];

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** الاستعلام الأساسي للمصدر: المنشأة والفروع المسموحة والفترة والفلاتر الثابتة */
    public static function query(string $key, ReportContext $ctx, array $filters): Builder
    {
        $f = fn ($k) => isset($filters[$k]) && (int) $filters[$k] > 0 ? (int) $filters[$k] : null;
        $branches = $f('branch') ? $ctx->branchIds->intersect([$f('branch')])->values() : $ctx->branchIds;

        return match ($key) {
            'sales_lines' => $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
                ->whereIn('invoices.branch_id', $branches)
                ->leftJoin('products', 'products.id', '=', 'invoice_items.product_id')
                ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
                ->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id')
                ->leftJoin('users', 'users.id', '=', 'invoices.user_id')
                ->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
                ->leftJoin('cash_registers', 'cash_registers.id', '=', 'invoices.cash_register_id')
                ->when($f('category'), fn ($q, $v) => $q->where('products.category_id', $v))
                ->when($f('cashier'), fn ($q, $v) => $q->where('invoices.user_id', $v))
                ->when($f('party'), fn ($q, $v) => $q->where('invoices.party_id', $v)),
            'invoices' => $ctx->invoices(DB::table('invoices'))
                ->whereIn('invoices.branch_id', $branches)
                ->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id')
                ->leftJoin('users', 'users.id', '=', 'invoices.user_id')
                ->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
                ->leftJoin('cash_registers', 'cash_registers.id', '=', 'invoices.cash_register_id')
                ->when($f('cashier'), fn ($q, $v) => $q->where('invoices.user_id', $v))
                ->when($f('party'), fn ($q, $v) => $q->where('invoices.party_id', $v)),
            'purchases' => DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->where('purchases.establishment_id', $ctx->estId)->whereIn('purchases.branch_id', $branches)
                ->where('purchases.status', 'received')->whereBetween('purchases.purchase_date', $ctx->range->dates())
                ->leftJoin('products', 'products.id', '=', 'purchase_items.product_id')
                ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->leftJoin('branches', 'branches.id', '=', 'purchases.branch_id')
                ->leftJoin('users', 'users.id', '=', 'purchases.user_id')
                ->leftJoin('parties', 'parties.id', '=', 'purchases.party_id')
                ->when($f('category'), fn ($q, $v) => $q->where('products.category_id', $v))
                ->when($f('cashier'), fn ($q, $v) => $q->where('purchases.user_id', $v))
                ->when($f('party'), fn ($q, $v) => $q->where('purchases.party_id', $v)),
            'stock' => DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')
                ->join('products', 'products.id', '=', 'stock_levels.product_id')
                ->where('products.establishment_id', $ctx->estId)->whereIn('locations.branch_id', $branches)
                ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
                ->leftJoin('branches', 'branches.id', '=', 'locations.branch_id')
                ->when($f('category'), fn ($q, $v) => $q->where('products.category_id', $v)),
            'cash' => DB::table('cash_movements')
                ->where('cash_movements.establishment_id', $ctx->estId)->whereIn('cash_movements.branch_id', $branches)
                ->whereBetween('cash_movements.created_at', $ctx->range->between())
                ->leftJoin('financial_accounts', 'financial_accounts.id', '=', 'cash_movements.financial_account_id')
                ->leftJoin('cash_registers', 'cash_registers.id', '=', 'cash_movements.cash_register_id')
                ->leftJoin('branches', 'branches.id', '=', 'cash_movements.branch_id')
                ->leftJoin('users', 'users.id', '=', 'cash_movements.user_id')
                ->leftJoin('parties', 'parties.id', '=', 'cash_movements.party_id')
                ->when($f('cashier'), fn ($q, $v) => $q->where('cash_movements.user_id', $v))
                ->when($f('party'), fn ($q, $v) => $q->where('cash_movements.party_id', $v)),
            'customers' => $ctx->invoices(DB::table('invoices'))
                ->whereIn('invoices.branch_id', $branches)
                ->join('parties', 'parties.id', '=', 'invoices.party_id')
                ->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id')
                ->when($f('cashier'), fn ($q, $v) => $q->where('invoices.user_id', $v)),
            'orders' => DB::table('online_orders')
                ->where('online_orders.establishment_id', $ctx->estId)->whereIn('online_orders.branch_id', $branches)
                ->whereNotIn('online_orders.status', OnlineOrder::UNPAID)
                ->whereBetween('online_orders.created_at', $ctx->range->between())
                ->leftJoin('online_stores', 'online_stores.id', '=', 'online_orders.online_store_id')
                ->leftJoin('branches', 'branches.id', '=', 'online_orders.branch_id')
                ->when($f('party'), fn ($q, $v) => $q->where('online_orders.party_id', $v)),
        };
    }

    /** اسم مترجم، وبديل كلمات المحل لمنشأة بلا نقطة بيع (TAS-3922) */
    public static function label(string $ar): string
    {
        return match ($ar) {
            'حركات الصندوق' => PosControls::words(__('حركات الصندوق'), __('المقبوضات والمصروفات')),
            'الكاشير' => PosControls::words(__('الكاشير'), __('الموظف')),
            default => __($ar),
        };
    }

    /** وصف المصادر للنافذة (JS): الأبعاد والمقاييس المسموحة لكل مصدر بأسماء مترجمة */
    public static function catalog(callable $can): array
    {
        // بلا نقطة بيع (TAS-3922): لا عمود «الصندوق»، والكاشير والصندوق بأسماء عامة
        $pos = PosControls::sellsPos(auth()->user()?->establishment);

        return collect(self::all())->filter(fn ($src) => $can($src['permission']))->map(fn ($src) => [
            'label' => self::label($src['label']),
            'filters' => $src['filters'],
            'dims' => collect($src['dims'])->when(! $pos, fn ($d) => $d->except('register'))->map(fn ($d) => self::label($d[0]))->all(),
            'measures' => collect($src['measures'])->map(fn ($m) => ['label' => __($m[0]), 'count' => (bool) ($m[3] ?? false)])->all(),
        ])->all();
    }
}
