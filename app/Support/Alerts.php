<?php

namespace App\Support;

use App\Models\CashMovement;
use App\Models\Cheque;
use App\Models\ChequeBook;
use App\Models\CustomerDeposit;
use App\Models\EmployeeLeave;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\McpCall;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\MessageLog;
use App\Models\OnlineOrder;
use App\Models\OrgDocument;
use App\Models\PointCashout;
use App\Models\PrepaidExpense;
use App\Models\Product;
use App\Models\ProductRecallContact;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\RegisterSession;
use App\Models\ServiceWallet;
use App\Models\ServiceWalletEntry;
use App\Models\StockBatch;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\VehicleLead;
use App\Platform\PosControls;
use App\Platform\ServiceBalance;
use App\Services\Aging;
use App\Services\Birthdays;
use App\Services\BranchCosts;
use App\Services\DigitalGoods;
use App\Services\MessageCredits;
use App\Services\Printing;
use App\Services\SlowStock;
use App\Services\StockPlanning;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * مركز التنبيهات: أشياء تحتاج إجراء الآن، حسب صلاحيات المستخدم وفروعه.
 * كل تنبيه: level (bad|warn|info)، title، detail، count، url.
 */
class Alerts
{
    /** @return list<array{key:string, level:string, title:string, detail:string, count:int, url:string}> */
    public static function for(User $u): array
    {
        // الروابط تُحفظ نسبية (المسار فقط) لأن الذاكرة مشتركة بين نطاقات البوابات (pos وmed)
        return Cache::remember('alerts:'.$u->id.':'.app()->getLocale(), 20, fn () => array_map(
            fn (array $a) => ['url' => self::relative($a['url'] ?? '')] + $a,
            self::build($u),
        ));
    }

    private static function relative(string $url): string
    {
        $parts = parse_url($url);

        return isset($parts['host']) ? ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '') : $url;
    }

    public static function forget(User $u): void
    {
        foreach (['ar', 'en'] as $locale) {
            Cache::forget('alerts:'.$u->id.':'.$locale);
        }
    }

    private static function build(User $u): array
    {
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $branches = $u->branchIds()->all();
        $est = $u->establishment_id;
        $out = [];
        $add = function (string $key, string $level, string $title, string $detail, int $count, string $url) use (&$out) {
            if ($count > 0) {
                $out[] = compact('key', 'level', 'title', 'detail', 'count', 'url');
            }
        };

        if ($u->can('quote')) {
            $q = fn () => Quotation::where('establishment_id', $est)->whereIn('branch_id', $branches);
            $late = $q()->where('status', 'ordered')->whereNotNull('delivery_on')->where('delivery_on', '<', $today);
            $add('orders_late', 'bad', __('أوامر بيع تأخر تسليمها'), __('قيمتها :amount — سلّمها أو حدّث الموعد', ['amount' => number_format((float) (clone $late)->sum('total'), 2)]), (clone $late)->count(), route('quotations.index', ['tab' => 'ordered']));
            $soon = $q()->where('status', 'ordered')->whereBetween('delivery_on', [$today, now($tz)->addDay()->toDateString()]);
            $add('orders_due', 'warn', __('أوامر بيع تسليمها اليوم أو غدًا'), __('جهّزها من المستودع'), $soon->count(), route('quotations.index', ['tab' => 'ordered']));
            $accepted = $q()->where('status', 'accepted')->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today));
            $add('quotes_accepted', 'warn', __('عروض وافق عليها العميل ولم تتأكد'), __('أكّدها أوامر بيع لحجز الكمية'), $accepted->count(), route('quotations.index'));
            $expiring = $q()->where('status', 'sent')->whereBetween('valid_until', [$today, now($tz)->addDays(3)->toDateString()]);
            $add('quotes_expiring', 'info', __('عروض تنتهي خلال 3 أيام بدون رد'), __('تابع العميل أو مدّد الصلاحية'), $expiring->count(), route('quotations.index'));
        }

        // بلا نقطة بيع (TAS-3922): لا طلبات فواتير للصندوق، ولا ذكر للنقطة أو الصندوق في الإرشاد
        $pos = PosControls::sellsPos($u->establishment);
        if ($u->can('sell')) {
            if ($pos) {
                $add('requests', 'warn', __('طلبات فواتير بانتظار الصندوق'), __('من تطبيق الموظفين'), InvoiceRequest::whereIn('branch_id', $branches)->where('status', 'pending')->count(), route('invoice-requests.index'));
            }
            $online = OnlineOrder::where('establishment_id', $est)->whereIn('branch_id', $branches);
            // الطلب الذي حجز كميته من وصوله لا يحتاج القبول لحجزها
            $held = (clone $online)->where('status', 'new')->where(fn ($w) => $w->where('holds_stock', true)->orWhereNotNull('source'))->exists();
            $add('online_new', 'bad', __('طلبات إلكترونية جديدة بانتظار القبول'), $held ? __('كميتها محجوزة، فاقبلها وابدأ التجهيز') : __('اقبلها لحجز الكمية وبدء التجهيز'), (clone $online)->where('status', 'new')->count(), route('online-orders.index', ['tab' => 'new']));
            $add('online_ready', 'info', __('طلبات إلكترونية جاهزة للتسليم'), $pos ? __('حصّلها من نقطة البيع عند الاستلام') : __('سلّمها للعميل وأصدر فاتورتها من صفحة الطلب'), (clone $online)->where('status', 'ready')->whereNull('invoice_id')->count(), route('online-orders.index', ['tab' => 'ready']));
            // طلبات استرجاع رقمية بانتظار رد التاجر (TAS-3960)
            $refunds = \App\Models\DigitalRefundRequest::where('establishment_id', $est)->where('status', 'pending')->whereHas('order', fn ($q) => $q->whereIn('branch_id', $branches));
            $firstRefund = (clone $refunds)->with('order:id,public_id')->oldest('id')->first();
            $add('digital_refunds', 'warn', __('طلبات استرجاع منتجات رقمية'), __('وافق على الاسترجاع أو ارفضه من صفحة الطلب'), (clone $refunds)->count(), $firstRefund ? route('online-orders.show', $firstRefund->order).'#refund-'.$firstRefund->id : route('online-orders.index'));
            $bd = Birthdays::upcoming($est, 0)->where('greeted', false)->count();
            $add('birthdays', 'info', __('أعياد ميلاد عملاء اليوم'), __('هنّئهم برسالة واتساب جاهزة'), $bd, route('customers', ['tab' => 'birthdays']));
            $rejected = Invoice::where('establishment_id', $est)->whereIn('branch_id', $branches)->where('zatca_status', 'rejected');
            $add('zatca_rejected', 'bad', __('فواتير رفضتها هيئة الزكاة'), __('راجعها وأعد إرسالها'), $rejected->count(), route('invoices.index', ['zatca_status' => 'rejected']));
        }

        if ($u->can('stock') && Vehicles::on($u->establishment)) {
            // طلبات العملاء من صفحة السيارة (TAS-2931): تجربة قيادة وتمويل ونقل
            $leads = VehicleLead::where('establishment_id', $est)->where('status', 'new')->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $branches));
            $add('vehicle_leads', 'warn', __('طلبات سيارات جديدة'), __('تجربة قيادة أو تمويل أو نقل — تواصل مع العميل'), $leads->count(), route('vehicles.leads'));
        }

        if ($u->can('sell') || $u->can('manage-cash')) {
            $expired = CustomerDeposit::where('establishment_id', $est)->whereIn('branch_id', $branches)->where('status', 'open')->whereNotNull('expires_on')->where('expires_on', '<', $today);
            $add('deposits_expired', 'warn', __('عربون منتهي الصلاحية ولم يُستخدم'), __('استخدمه في فاتورة أو رده للعميل'), $expired->count(), route('deposits.index'));
        }

        // طابعات متعطلة (TAS-2886): آخر طباعة عليها فشلت، وتذاكر المطبخ في الطابور تنتظر
        if ($u->can('settings') || $u->can('sell') || $u->can('kitchen')) {
            $bad = Printing::failing($u);
            $add('printers_failing', 'bad', __('طابعة متعطلة'), $bad->pluck('name')->take(3)->implode('، '), $bad->count(), route($u->can('settings') ? 'printers.index' : 'dashboard'));
        }

        if ($u->can('settings')) {
            // طلبات صرف نقاط الإحالة نقدًا (TAS-2974) تنتظر اعتماد التاجر
            $add('cashouts_pending', 'warn', __('طلبات صرف نقاط إحالة بانتظار الاعتماد'), $pos ? __('ادفعها من الصندوق أو ارفضها بسبب') : __('اعتمدها وادفعها أو ارفضها بسبب'), PointCashout::where('establishment_id', $est)->where('status', 'pending')->count(), route('loyalty.index').'#cashouts');
        }

        if ($u->can('sell') || $u->can('stock')) {
            // استدعاءات مفتوحة فيها عملاء ما تواصلنا معهم
            $recallPending = ProductRecallContact::where('status', 'pending')->whereHas('recall', fn ($q) => $q->where('establishment_id', $est)->where('status', 'open'));
            $add('recall_pending', 'bad', __('عملاء متأثرون باستدعاء منتج'), __('تواصل معهم لإرجاع القطعة أو معالجتها'), $recallPending->count(), route('recalls.index', ['status' => 'open']));
        }

        if ($u->can('manage-cash')) {
            // الرابط لتقرير الأعمار لمن يملك التقارير، وإلا لقائمة الأطراف المدينة
            $aging = fn ($side) => $u->can('reports') ? route('reports.show', ['receivables-aging', 'party_type' => $side])
                : route($side, ['tab' => $side === 'customers' ? 'debtors' : 'payable']);
            // آجل العملاء المتأخر عن تاريخ استحقاقه (الرصيد القائم موزّع FIFO)
            $late = Aging::parties($est, 'customers')->filter(fn ($r) => $r['overdue'] > 0);
            $add('receivables_overdue', $late->contains(fn ($r) => $r['buckets']['over'] > 0) ? 'bad' : 'warn', __('عملاء تأخروا عن سداد الآجل'),
                __('المتأخر :amount — تابع التحصيل', ['amount' => number_format((float) $late->sum('overdue'), 2)]), $late->count(), $aging('customers'));
            // مستحقات الموردين: المتأخر أو اللي يستحق خلال 7 أيام
            $due = Aging::parties($est, 'suppliers')->flatMap(fn ($r) => $r['docs'])->filter(fn ($d) => $d['days'] >= -7);
            $add('payables_due', $due->contains(fn ($d) => $d['days'] > 0) ? 'warn' : 'info', __('فواتير موردين مستحقة السداد'), __('متأخرة أو تستحق خلال 7 أيام — بمبلغ :amount', ['amount' => number_format((float) $due->sum('open'), 2)]),
                $due->count(), $aging('suppliers'));

            // عهد المندوبين/المحصّلين: تجاوز الحد، أو نقد ما تسلّم من أكثر من 24 ساعة
            $custodians = FinancialAccount::where('establishment_id', $est)->whereNotNull('custodian_id')->where('balance', '>', 0)->with('custodian:id,public_id,establishment_id,role,all_branches,custody_limit')->get()
                ->filter(fn ($a) => $a->custodian && $a->custodian->branchIds()->intersect($branches)->isNotEmpty());
            $over = $custodians->filter(fn ($a) => $a->custodian->custody_limit !== null && (float) $a->balance > (float) $a->custodian->custody_limit);
            $add('custody_over_limit', 'bad', __('عهدة نقدية تجاوزت الحد'), __('استلم النقد من المندوب/المحصّل — بمبلغ :amount', ['amount' => number_format((float) $over->sum('balance'), 2)]), $over->count(), route('online-orders.drivers'));
            $staleCut = now()->subDay();
            $stale = $custodians->reject(fn ($a) => $over->contains('id', $a->id))->filter(fn ($a) => CashMovement::where('financial_account_id', $a->id)->where('direction', 'in')
                ->where('category', 'customer_payment')->active()->whereNull('custody_transfer_id')->where('created_at', '<', $staleCut)->exists()
                || OnlineOrder::where('driver_id', $a->custodian_id)->where('collected_method', 'cash')->whereNull('driver_settlement_id')->where('delivered_at', '<', $staleCut)->exists());
            $add('custody_stale', 'warn', __('نقد في العهدة من أكثر من يوم'), __('سلّمه للصندوق من «عهدة المندوبين»'), $stale->count(), route('online-orders.drivers'));

            // الشيكات: المستلمة اللي جا تاريخها (أودعها)، والصادرة اللي تستحق خلال 3 أيام (جهّز رصيد البنك)
            $chq = fn ($d) => Cheque::where('establishment_id', $est)->whereIn('branch_id', $branches)->where('direction', $d)->where('status', 'pending');
            $add('cheques_in_due', 'warn', __('شيكات مستلمة حلّ تاريخ استحقاقها'), __('أودعها في البنك وسجّل التحصيل'), $chq('in')->whereDate('due_date', '<=', $today)->count(), route('cheques.index', ['dir' => 'in', 'due' => 'overdue']));
            $add('cheques_with_collector', 'warn', __('أوراق شيكات مع المحصّلين من أكثر من يوم'), __('استلمها منهم في المكتب قبل الإيداع'), $chq('in')->withCollector()->where('created_at', '<', $staleCut)->count(), route('cheques.index', ['dir' => 'in', 'holder' => 'collector']));
            $low = ChequeBook::where('establishment_id', $est)->where('is_active', true)->whereRaw('last_number - next_number + 1 <= 5')->count();
            $add('cheque_book_low', 'info', __('دفتر شيكات أوشك على النفاد'), __('بقيت 5 أوراق أو أقل — اطلب دفترًا جديدًا من البنك'), $low, route('cheques.index', ['dir' => 'out']));
            $add('cheques_out_due', 'info', __('شيكات صادرة تستحق خلال 3 أيام'), __('تأكد أن رصيد البنك يغطيها'), $chq('out')->whereDate('due_date', '<=', now($tz)->addDays(3)->toDateString())->count(), route('cheques.index', ['dir' => 'out', 'due' => 'week']));

            $long = RegisterSession::whereNull('closed_at')->where('opened_at', '<', now()->subHours(14))
                ->whereHas('cashRegister', fn ($w) => $w->whereIn('branch_id', $branches));
            $add('sessions_long', 'warn', __('ورديات مفتوحة أكثر من 14 ساعة'), __('أغلقها وطابق النقد'), $long->count(), route('sessions.index'));
        }

        if ($u->can('stock')) {
            $low = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')->join('products', 'products.id', '=', 'stock_levels.product_id')
                ->whereIn('locations.branch_id', $branches)->where('products.type', 'stock')->where('products.is_active', true)
                ->where('stock_levels.reorder_level', '>', 0)->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')->count();
            // الدفعات: المنتهي في المخزون (لازم يتلف) والقريب من الانتهاء خلال 30 يوم (بيعه أولًا أو ارجعه للمورد)
            $batches = fn () => DB::table('stock_batches')->join('locations', 'locations.id', '=', 'stock_batches.location_id')->whereIn('locations.branch_id', $branches)->where('stock_batches.quantity', '>', 0);
            $add('batches_expired', 'bad', __('دفعات منتهية الصلاحية في المخزون'), __('لا يمكن بيعها — أتلفها أو أرجعها للمورد'), $batches()->where('stock_batches.expires_on', '<', $today)->count(), route('batches.index', ['state' => 'expired']));
            $add('batches_soon', 'warn', __('دفعات تنتهي خلال 30 يوم'), __('قدّمها في العرض أو أنشئ لها عرضًا ترويجيًا'), $batches()->whereBetween('stock_batches.expires_on', [$today, now($tz)->addDays(StockBatch::SOON_DAYS)->toDateString()])->count(), route('batches.index', ['state' => 'soon']));
            $trq = TransferRequest::whereIn('from_branch_id', $branches)->where('status', 'pending');
            $add('trq_pending', (clone $trq)->where('priority', 'urgent')->exists() ? 'warn' : 'info', __('طلبات تحويل مخزون مطلوب منك صرفها'), __('من فروع/مواقع أخرى — اصرفها أو ارفضها'), $trq->count(), route('transfer-requests.index', ['tab' => 'pending']));
            // المخزون الراكد بلا عرض بعد (TAS-3181): ملخص محفوظ ساعة لكل منشأة
            if ($u->can('settings') && Addons::on($u->establishment, 'promotions')) {
                $slow = SlowStock::summary($u->establishment);
                $add('slow_stock', 'info', __('أصناف راكدة لها عرض مقترح'), __('قيمتها المجمّدة :amount — أنشئ العرض المقترح بضغطة', ['amount' => number_format($slow['value'], 2)]), $slow['open'], route('promotions.slow-stock'));
            }
            $add('low_stock', 'info', __('أصناف وصلت حد الطلب'), __('اطلبها من المورد أو حوّلها من مستودع آخر'), $low, route('products', ['low' => 1]));
            // رموز المنتجات الرقمية عند حد التنبيه أو أقل (TAS-2775)
            $digital = Product::where('establishment_id', $u->establishment_id)->where('type', 'digital')->where('digital_kind', 'codes')->where('is_active', true)->get(['id', 'digital']);
            $codes = DigitalGoods::available($digital->pluck('id')->all());
            $add('digital_low', 'warn', __('منتجات رقمية قاربت رموزها على النفاد'), __('استورد رموزًا جديدة قبل أن يتوقف البيع'), $digital->filter(fn ($p) => $codes[$p->id] <= (int) DigitalGoods::setting($p, 'low_at'))->count(), route('digital.index'));
        }

        // «نبّهني عند التوفر» (TAS-2781): أصناف نافدة عليها طلبات عملاء المتجر الإلكتروني
        if ($u->can('settings')) {
            $wanted = DB::table('stock_alerts')->join('online_stores', 'online_stores.id', '=', 'stock_alerts.online_store_id')
                ->where('online_stores.establishment_id', $u->establishment_id)->whereNull('stock_alerts.notified_at')->distinct()->count('stock_alerts.product_id');
            $add('stock_alerts', 'info', __('أصناف نافدة يطلبها عملاء المتجر'), __('عملاء طلبوا تنبيهًا حين تتوفر — اطلبها من المورد'), $wanted, route('online-stores.stock-alerts'));
        }
        // المساعد الذكي (TAS-2967): تعديلات تنتظر الموافقة، ومحاولات مرفوضة على أقسام أو بيانات مقفلة، وما عدّله اليوم
        if ($u->can('settings') && McpGrant::where('establishment_id', $u->establishment_id)->whereNull('revoked_at')->exists()) {
            $est = $u->establishment_id;
            $add('mcp_pending', 'warn', __('تعديلات المساعد الذكي بانتظار موافقتك'), __('راجعها وانشرها أو ارفضها'), McpChange::where('establishment_id', $est)->where('status', 'pending')->count(), route('ai-assistants.index', ['tab' => 'history']));
            $add('mcp_refused', 'bad', __('حاول المساعد الذكي الوصول إلى ما أقفلته'), __('خلال 24 ساعة — راجع سجل النشاط'), McpCall::where('establishment_id', $est)->where('created_at', '>=', now()->subDay())->whereIn('outcome', ['denied', 'locked'])->count(), route('ai-assistants.index', ['tab' => 'activity', 'outcome' => 'refused']));
            $add('mcp_writes', 'info', __('عدّل المساعد الذكي في منشأتك اليوم'), __('كل تعديل مسجل ويمكن التراجع عنه'), McpCall::where('establishment_id', $est)->where('created_at', '>=', now(config('app.display_timezone'))->startOfDay())->where('writes', true)->where('outcome', 'ok')->count(), route('ai-assistants.index', ['tab' => 'activity', 'kind' => 'writes']));
        }

        if ($u->can('purchase')) {
            $poLate = PurchaseOrder::whereIn('branch_id', $branches)->whereIn('status', PurchaseOrder::OPEN)->whereNotNull('expected_on')->where('expected_on', '<', $today)->count();
            $prPending = PurchaseRequest::whereIn('branch_id', $branches)->where('status', 'pending')->count();
            $add('pr_pending', 'info', __('طلبات شراء داخلية بانتظار الاعتماد'), __('اعتمدها أو ارفضها ثم حوّلها لأمر شراء'), $prPending, route('purchase-requests.index', ['tab' => 'pending']));
            // تخلص خلال أسبوع حسب سرعة البيع (ولسه ما انطلبت كفاية في أوامر مفتوحة)
            $locs = DB::table('locations')->whereIn('branch_id', $branches)->pluck('id');
            $runout = rescue(fn () => StockPlanning::plan($est, $locs)->filter(fn ($r) => $r->stock > 0 && $r->cover !== null && $r->cover < 7 && $r->suggested > 0)->count(), 0, true);
            $add('stock_runout', 'warn', __('أصناف تنفد خلال أسبوع حسب سرعة البيع'), __('الطلبيات الذكية تجمعها حسب المورد — أمر شراء بضغطة'), $runout, route('smart-reorder.index'));
            $add('po_late', 'warn', __('أوامر شراء متأخرة عن موعد التسليم'), __('تابعها مع المورد أو أغلق الباقي'), $poLate, route('purchase-orders.index', ['tab' => 'late']));
        }

        if ($u->can('accounting')) {
            $audit = $u->establishment?->settings['ledger_audit']['failed'] ?? [];
            $add('ledger_audit', 'bad', __('فحص سلامة الدفاتر وجد فرقًا'), __(':issues — راجع القيود أو شغّل إعادة الترحيل', ['issues' => implode('، ', array_slice($audit, 0, 2))]), count($audit), route('accounting.home'));
            $ending = PrepaidExpense::where('establishment_id', $est)->where('status', 'active')->get()
                ->filter(fn ($p) => $p->endMonth() <= now($tz)->addMonths(2)->format('Y-m'));
            // إيجار الفروع وفواتير خدماتها (TAS-2865) — تُدفع من ملف الفرع (صفحة الفروع تحتاج صلاحية الإعدادات)
            $bc = ! $u->can('settings') ? ['late' => 0, 'soon' => 0, 'bills' => 0, 'ending' => 0, 'period' => ''] : app(BranchCosts::class)->alerts($est);
            $add('lease_late', 'bad', __('دفعات إيجار فروع متأخرة'), __('ادفعها من ملف الفرع ← الملكية والإيجار'), $bc['late'], route('branches.index'));
            $add('lease_due', 'warn', __('دفعات إيجار تستحق خلال 15 يومًا'), __('جهّز الدفع قبل موعد الاستحقاق'), $bc['soon'], route('branches.index'));
            $add('utility_bills', 'info', __('فواتير خدمات لم تُسجَّل لشهر :period', ['period' => "\u{2066}".$bc['period']."\u{2069}"]), __('سجّلها من ملف الفرع ← الخدمات'), $bc['bills'], route('branches.index'));
            $add('lease_ending', 'warn', __('عقود إيجار فروع تقترب نهايتها'), __('قرّر التجديد أو الإخلاء قبل موعد الإشعار'), $bc['ending'], route('branches.index'));
            $add('prepaid_ending', 'info', __('مصروفات مقدمة تنتهي خلال شهرين'), __(':items — جدّد العقد', ['items' => $ending->pluck('description')->take(2)->implode('، ')]), $ending->count(), route('accounting.prepaids'));
        }

        if ($u->can('settings')) {
            // وثائق المنشأة والفروع: المنتهية، والتي دخلت مدة التنبيه المختارة لكل وثيقة
            $docs = OrgDocument::current()->where('establishment_id', $est)->whereNotNull('expires_on')
                ->whereDate('expires_on', '<=', now($tz)->addDays(max(OrgDocument::ALERT_DAYS))->toDateString())->get(['id', 'expires_on', 'alert_days']);
            $states = $docs->map(fn ($d) => $d->state()[0]);
            $add('org_docs_expired', 'bad', __('وثائق منشأة أو فروع منتهية'), __('جدّدها وارفع النسخة الجديدة'), $states->filter(fn ($s) => $s === 'expired')->count(), route('structure', ['doc_state' => 'expired']).'#documents');
            $add('org_docs_soon', 'warn', __('وثائق منشأة أو فروع تنتهي قريبًا'), __('ابدأ تجديدها قبل الانتهاء'), $states->filter(fn ($s) => $s === 'soon')->count(), route('structure', ['doc_state' => 'soon']).'#documents');
            // رصيد الرسائل (TAS-2883): ما لم يُرسل لنفاده خلال أسبوع، وانخفاضه لمنشأة ترسل رسائل ثانوية
            $blocked = MessageLog::where('establishment_id', $est)->where('status', 'blocked')->where('created_at', '>=', now()->subDays(7))->count();
            $add('messages_blocked', 'bad', __('رسائل لعملائك لم تُرسل لنفاد رصيد الرسائل'), __('خلال 7 أيام — اشحن الرصيد لتعود'), $blocked, route('message-credits.show', ['status' => 'blocked']));
            $usesPaid = ! $blocked && MessageLog::where('establishment_id', $est)->where('tier', 'secondary')->where('created_at', '>=', now()->subDays(30))->exists();
            // رصيد الخدمات (TAS-3762): لا يكفي تجديدًا قريبًا يُدفع منه، لمنشأة استعملت الرصيد
            $sw = ServiceWallet::query()->where('establishment_id', $est)->first();
            $swNeed = $sw && $sw->renew_source === 'wallet' && ServiceWalletEntry::query()->where('establishment_id', $est)->exists() ? ServiceBalance::upcoming($est) : 0;
            $add('service_balance_short', 'warn', __('رصيد الخدمات لا يكفي للتجديد القادم'), __('التجديد :amount ريال — اشحن الرصيد حتى لا يتوقف اشتراكك', ['amount' => number_format($swNeed, 2)]),
                (int) ($swNeed > 0 && ServiceBalance::spendable($est) + 0.004 < $swNeed), route('service-wallet.show'));
            $add('messages_low', 'warn', __('رصيد الرسائل منخفض'), __('المتبقي :amount ريال — اشحنه قبل أن تتوقف رسائل التذكير والتنبيه', ['amount' => number_format(MessageCredits::balance($est), 2)]), (int) ($usesPaid && MessageCredits::isLow($est)), route('message-credits.show'));
        }
        if ($u->can('hr')) {
            $leaves = EmployeeLeave::where('establishment_id', $est)->where('status', 'pending')->whereHas('employee', fn ($w) => $w->whereIn('branch_id', $branches));
            $add('leaves', 'info', __('إجازات بانتظار الاعتماد'), __('اعتمدها أو ارفضها'), $leaves->count(), route('hr.leaves'));
        }

        $rank = ['bad' => 0, 'warn' => 1, 'info' => 2];
        usort($out, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        return $out;
    }
}
