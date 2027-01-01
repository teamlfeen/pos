<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\MenuOrderChange;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Services\BranchMenu;
use App\Services\Loyalty;
use App\Services\MenuOrderChanges;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use App\Services\MenuSlug;
use App\Services\RestaurantOrders;
use App\Services\Seating;
use App\Services\StoreCustomers;
use App\Services\TableRequests;
use App\Support\Barcode;
use App\Support\BranchBrand;
use App\Support\InvoicePdf;
use App\Support\Locales;
use App\Support\MenuDesign;
use App\Support\MenuReceipt;
use App\Support\SalesPolicy;
use App\Support\StoreDomain;
use App\Wallet\Images;
use App\Wallet\OrderPass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** صفحة الطاولة العامة (من رمز QR، بلا دخول): قائمة الطعام، والطلب، واستدعاء النادل، وطلب الحساب */
class TableMenuController extends Controller
{
    public function __construct(private readonly TableRequests $requests) {}

    public function show(Request $request, string $token): View|RedirectResponse
    {
        $table = $this->table($token);
        if ($back = $this->switchLang($request, StoreDomain::route('table.menu', $token))) {
            return $back;
        }

        return $this->render($table->branch, $table);
    }

    /** قائمة الفرع بلا طاولة: عرض فقط، مع الاتصال والموقع والطلب من المتجر الإلكتروني إن وُجد */
    public function branch(Request $request, string $token): View|RedirectResponse
    {
        self::locale($request);
        $branch = MenuSlug::find($token) ?? abort(404);
        abort_unless(BranchMenu::enabled($branch), 404);
        // الرابط القديم بالرمز (رموز QR المطبوعة) يُحوَّل دائمًا إلى امتداد الفرع إن اختاره التاجر (TAS-3044)
        if ($branch->menu_slug && $token !== $branch->menu_slug) {
            $qs = $request->getQueryString();

            return redirect()->away($branch->menuUrl().($qs ? '?'.$qs : ''), 301);
        }
        if ($back = $this->switchLang($request, StoreDomain::route('branch.menu', $branch->menuKey()))) {
            return $back;
        }

        return $this->render($branch, null);
    }

    /** طلب الزبون من قائمة الفرع بالطريقة التي اختارها (محلي، استلام، من السيارة، توصيل) — ينتظر تأكيد الكاشير */
    public function branchOrder(Request $request, string $token, MenuOrdering $ordering): JsonResponse
    {
        $branch = $this->menuBranch($token);
        $methods = MenuOrdering::enabled($branch);
        abort_unless($methods, 403, __('الطلب من المنيو غير متاح. اطلب عند الصندوق.'));
        // العميل الداخل بحسابه (TAS-3157): اسمه وجواله من حسابه
        $customer = StoreCustomers::current($branch->establishment_id);
        if ($customer) {
            $request->merge(['name' => $customer->name, 'phone' => $customer->phone ?: $request->input('phone')]);
        }
        $data = $request->validate(MenuOrdering::orderRules($methods, $branch), [], MenuOrdering::orderAttributes());
        if (! RestaurantOrders::branchOn($branch)) {
            // منيو التجزئة (TAS-2970): طلب إلكتروني على متجر الفرع، ويتابعه العميل من رابطه
            $order = $ordering->retailOrder($branch, $data, $customer);
            // الدفع الإلكتروني (TAS-3389): صفحة الدفع في متجر الفرع بالطريقة المختارة
            $pay = $order->status === 'pending_payment' ? StoreDomain::route('store.pay', $order->public_token) : null;

            return response()->json(['id' => null, 'number' => $order->number, 'track' => StoreDomain::route('store.track', $order->public_token), 'pay_url' => $pay], 201);
        }
        $req = $ordering->order($branch, $data, $customer);
        // الدفع الإلكتروني (TAS-3389): الطلب ينتظر الدفع، والزبون إلى صفحته ثم إلى الإيصال
        $pay = $req->status === MenuPayments::UNPAID ? app(MenuPayments::class)->start($req, $req->contact['pay'], $request->ip()) : null;

        return response()->json(['id' => $req->id, 'number' => MenuReceipt::ref($req), 'receipt' => route('branch.menu.receipt', [$token, $req->public_id], false), 'pay_url' => $pay], 201);
    }

    /**
     * صفحة تأكيد الطلب وإيصاله (TAS-3140): رابط دائم برمز الطلب العشوائي، فيه رمز QR للمتابعة والطباعة والتحميل.
     * و?embed=1 لعرضه في النافذة السفلية داخل المنيو (TAS-3399): بلا زر العودة، والروابط تفتح في المنيو نفسه.
     */
    public function branchReceipt(Request $request, string $token, string $order): View
    {
        [$branch, $req] = $this->receiptRequest($token, $order);

        return view('restaurant.menu-receipt', MenuReceipt::data($req, $this->orderLines($branch, $req->items ?? []), self::ready($req)) + [
            'menuUrl' => $branch->menuUrl(), 'statusUrl' => route('branch.menu.status', $token, false),
            'pdfUrl' => route('branch.menu.receipt.pdf', [$token, $order], false), 'selfUrl' => route('branch.menu.receipt', [$token, $order]),
            'embed' => $embed = $request->boolean('embed'),
            'changes' => MenuOrderChanges::forReceipt($req, $token), // TAS-3403
            // داخل المنيو يتبع مظهره الحالي (?theme=light|dark)، والصفحة المستقلة تتبع إعداد تصميم المنيو
            'theme' => $embed && in_array($request->query('theme'), ['light', 'dark'], true) ? $request->query('theme') : MenuDesign::for($branch)['mode'],
        ]);
    }

    /** «أضف إلى المحفظة» من إيصال طلب المنيو (TAS-3936): تُصدر بطاقة الطلب عند أول طلب، ثم ملف Apple أو رابط Google */
    public function branchWallet(string $token, string $order, string $platform): RedirectResponse
    {
        [, $req] = $this->receiptRequest($token, $order);
        abort_unless(OrderPass::on($req->branch->establishment), 404);
        $pass = OrderPass::issue($req);

        return redirect(StoreDomain::route('wallet.'.$platform, $pass->serial, true, $req->branch->establishment));
    }

    /** الإيصال ملف PDF بعرض الورق الحراري (80 ملم)، و?dl=1 للتحميل */
    public function branchReceiptPdf(Request $request, string $token, string $order): Response
    {
        [$branch, $req] = $this->receiptRequest($token, $order);
        $data = MenuReceipt::data($req, $this->orderLines($branch, $req->items ?? []), self::ready($req));
        $name = __('إيصال طلب :n', ['n' => $data['number'] ? '#'.$data['number'] : $data['ref']]);
        $html = view('restaurant.menu-receipt-pdf', $data + ['qr' => Barcode::qrDataUri(route('branch.menu.receipt', [$token, $order]), 160)])->render();
        $height = 150 + count($data['lines']) * 10 + count($data['details']) * 5 + ($data['notes'] || $data['gift'] ? 12 : 0);

        return response(InvoicePdf::fromHtml($html, $name, 80, $height), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('dl') ? 'attachment' : 'inline').'; filename="receipt-'.$data['ref'].'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** طلب العميل تعديل طلبه المجدول من إيصاله (TAS-3403): إن سمح الفرع وقبل المهلة، ويقرره المطعم */
    public function branchChange(Request $request, string $token, string $order, MenuOrderChanges $changes): JsonResponse
    {
        [, $req] = $this->receiptRequest($token, $order);
        if (! MenuOrderChanges::settings($req->branch)['customer']) {
            throw ValidationException::withMessages(['change' => __('المطعم لا يتيح تعديل الطلب من المنيو. تواصل معه.')]);
        }
        $c = $changes->propose($req, 'customer', $request->validate(MenuOrderChanges::rules(), [], MenuOrdering::orderAttributes()));

        return response()->json(['ok' => true, 'change' => MenuOrderChanges::payload($c)]);
    }

    /** قرار العميل على عرض المطعم (قبول أو رفض)، أو سحب طلبه. القبول قد يُرجع رابط دفع الفرق */
    public function branchChangeDecide(string $token, string $order, string $change, string $action, MenuOrderChanges $changes): JsonResponse
    {
        [, $req] = $this->receiptRequest($token, $order);
        $c = MenuOrderChange::where('table_request_id', $req->id)->findOrFail((int) $change);
        $pay = match ($action) {
            'accept' => $changes->accept($c, 'customer'),
            'reject' => $changes->reject($c, 'customer'),
            default => $changes->cancel($c, 'customer'),
        };

        return response()->json(['ok' => true, 'pay_url' => $pay ?: null]);
    }

    /** @return array{0: Branch, 1: TableRequest} */
    private function receiptRequest(string $token, string $order): array
    {
        $branch = $this->menuBranch($token);
        $req = TableRequest::with('branch.establishment', 'diningTable', 'restaurantOrder.invoice')
            ->where(['branch_id' => $branch->id, 'public_id' => $order, 'kind' => 'order'])->whereNotNull('service')->firstOrFail();

        return [$branch, $req];
    }

    /** حالة طلبات هذا الجهاز من قائمة الفرع (أرقامها محفوظة فيه)، ورقم طلب المطعم بعد التأكيد */
    public function branchStatus(Request $request, string $token): JsonResponse
    {
        $branch = $this->menuBranch($token);
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 20);

        return response()->json([
            // صف الطلب في المنيو (TAS-3399، TAS-3401): المرجع والوقت والحالة وتبويبها والمبلغ، ورابط الإيصال ورابط إكمال الدفع
            'requests' => $ids ? TableRequest::with('restaurantOrder')->where('branch_id', $branch->id)->whereNotNull('service')->whereIn('id', $ids)->get()
                ->map(fn ($r) => MenuReceipt::row($r, $token, self::ready($r)))->values() : [],
        ]);
    }

    /** مواعيد يوم يختاره العميل من التقويم للطلب المجدول (TAS-3637): ما بعد أقصى مدة أو قبل اليوم يرجع بلا مواعيد */
    public function branchSlots(Request $request, string $token): JsonResponse
    {
        $branch = $this->menuBranch($token);
        $data = $request->validate(['way' => ['required', 'string'], 'date' => ['required', 'date_format:Y-m-d']]);
        $s = MenuOrdering::settings($branch)[$data['way']] ?? null;
        abort_unless($s && in_array($data['way'], MenuOrdering::enabled($branch), true) && ($s['timing'] ?? 'now') !== 'now' && RestaurantOrders::branchOn($branch), 404);

        return response()->json(['day' => MenuOrdering::slots($branch, $data['way'], null, $data['date'])[0] ?? null]);
    }

    /** الطلب جاهز: وصل المطبخ وكل تذاكره جاهزة أو قُدّمت، أو دُفع وأُغلق */
    public static function ready(TableRequest $r): bool
    {
        $o = $r->restaurantOrder;
        if (! $o) {
            return false;
        }
        $statuses = $o->tickets()->pluck('status');

        return $statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['ready', 'served'], true));
    }

    private function menuBranch(string $token): Branch
    {
        self::locale(request());
        $branch = MenuSlug::find($token) ?? abort(404);
        abort_unless(BranchMenu::enabled($branch), 404);
        // الإيصال والحالة وطلب الزبون: «المطبخ» و«المطعم» باسمي القسم والمنشأة حسب النشاط («اعتذر محل الحلويات عن الطلب»)
        \App\Support\PrepStation::useBranch($branch);
        \App\Support\PrepStation::useVenue($branch);

        return $branch;
    }

    /** شعار المنشأة مربعًا (PNG) برابط عام: لرأس القائمة ولمعاينة الرابط عند مشاركته (og:image) */
    public function logo(Request $request, string $token): Response
    {
        $branch = MenuSlug::find($token) ?? abort(404);

        // شعار هوية الفرع إن كانت له (TAS-2971)، وإلا شعار المنشأة
        // والشعار الخاص بالمنيو إن اختاره التاجر (TAS-3046)
        // ‎?clear=1 لرأس الصفحة: بلا لوحة بيضاء فيبقى الشعار الشفاف شفافًا، ومعاينة الرابط (og:image) على الأبيض
        $logo = MenuDesign::logoPath($branch);
        $png = $request->boolean('clear') ? Images::clear($branch->establishment, 600, $logo) : Images::square($branch->establishment, 600, $logo);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** صورة غلاف المنيو أو الفيديو (TAS-2963): عامة، والاسم فيه رمز عشوائي فتُخزّن سنة، والفيديو يدعم الطلب الجزئي (Range) */
    public function media(string $file): BinaryFileResponse
    {
        $path = 'menu-media/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);
        $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'mp4' => 'video/mp4', 'webm' => 'video/webm', default => 'image/webp'
        };

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /**
     * @param  ?array  $layout  معاينة إعداد منيو لم يُحفظ بعد (من صفحة الإعداد)، فلا طلب منها
     * @param  ?array  $design  معاينة تصميم لم يُحفظ بعد (TAS-2963)
     */
    public function render(Branch $branch, ?DiningTable $table, ?array $layout = null, ?array $design = null): View
    {
        $est = $branch->establishment;
        \App\Support\PrepStation::useBranch($branch); // «وصل طلبك إلى المطبخ» باسم قسم الفرع (TAS-3925)
        \App\Support\PrepStation::useVenue($branch); // «المطعم» باسم المنشأة حسب نشاطها (طلب حسن 25/12)
        $preview = $layout !== null || $design !== null;
        $design = MenuDesign::clean($design ?? MenuDesign::for($branch));
        $menu = $this->requests->menu($branch, $layout);
        // الاسم الثاني والأيقونة (TAS-2973) فقط حين يعرضهما التصميم
        $drop = array_keys(array_filter(['name2' => ! $design['art']['name2'], 'icon' => ! $design['art']['icons']]));
        if ($drop) {
            $menu = array_map(fn ($c) => ['items' => array_map(fn ($p) => array_diff_key($p, array_flip($drop)), $c['items'])] + $c, $menu);
        }
        // خيارات الشراء (TAS-3046): رقم أي خيار يدل على بطاقته
        $byId = collect($menu)->pluck('items')->flatten(1)->reduce(fn ($m, $p) => $m + [$p['id'] => $p] + array_fill_keys(array_column($p['opts'] ?? [], 'id'), $p), []);
        $methods = $table || $preview ? null : MenuOrdering::forMenu($branch);
        // خارج ساعات المنيو (TAS-2947) يُتصفح المنيو بلا طلب
        $open = BranchMenu::openNow($branch);
        $ordering = ! $preview && $open && ($table ? TableRequests::ordering($branch) : (bool) $methods['methods']);
        $store = $table ? null : OnlineStore::query()->where(['branch_id' => $branch->id, 'is_active' => true])->first();
        $address = Branch::addressLine($branch->sellerAddress());
        $logo = MenuDesign::logoPath($branch, $design);
        $logoUrl = route('branch.menu.logo', ['token' => $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token, 'v' => substr(md5((string) $logo), 0, 8)]);

        // «الأكثر طلبًا» (TAS-3636): من المبيعات أو بأصناف يختارها التاجر وترتيبه، بالعدد الذي يحدده؛ والنافد لا يظهر
        $pp = $design['popular'];
        $popular = collect($pp['source'] === 'manual' ? $pp['ids'] : TableRequests::popular($branch))->map(fn ($id) => $byId[$id] ?? null)
            ->filter(fn ($p) => $p && ! $p['out'])->unique('id')->take($pp['limit'])->values();
        // أول قسم بين الأقسام (طلب حسن 20/12): شريحته الأولى والمختارة عند الفتح، وبطاقات الأصناف نفسها، بدل الكتلة المستقلة
        $popCat = $design['show']['popular_row'] && $pp['as'] === 'cat' && $popular->isNotEmpty();
        if ($popCat) {
            $en = app()->getLocale() === 'en';
            array_unshift($menu, ['id' => 'top', 'top' => true, 'name' => ($en ? $pp['title_en'] : null) ?: ($en ? null : $pp['title']) ?: __('الأكثر طلبًا'), 'img' => null,
                'icon' => '<svg class="size-full" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22c4 0 7-2.7 7-6.8 0-3.9-2.6-6.4-4.4-8.6-.4 1.9-1.4 3.2-2.6 3.9C12.4 7 11 4.3 8.6 2c.2 3.6-3.6 6.6-3.6 11.2C5 18.3 8 22 12 22z"/></svg>',
                'items' => $popular->all()]);
        }

        // «اصنع علبتك» (TAS-4283): أصناف القسم المختار التي تُضاف مباشرة (بلا خيارات شراء ولا إضافات إجبارية ولا كمية موزونة أو بخطوة)، حتى 12 صنفًا
        $bd = $design['builder'];
        $builder = $bd['category'] ? collect(collect($menu)->first(fn ($c) => ($c['id'] ?? null) === $bd['category'])['items'] ?? [])
            ->filter(fn ($p) => empty($p['opts']) && ! collect($p['mods'] ?? [])->contains(fn ($g) => $g['min'] > 0) && ($p['q']['step'] ?? 1) == 1 && empty($p['q']['weighed']))
            ->take(12)->map(fn ($p) => ['add' => $p['id'], 'name' => $p['name'], 'price' => $p['price'], 'offer' => null, 'stock' => $p['out'] ? 0 : null, 'img' => $p['img'] ?? null])->values() : collect();

        return view('restaurant.menu', [
            'builder' => $builder,
            // العروض المختارة (TAS-3166): بترتيب التاجر، والمتغير يظهر ببطاقة أصله
            'offers' => collect($design['offers']['ids'])->map(fn ($id) => $byId[$id] ?? null)->filter()->unique('id')->values()->all(),
            'searchNames' => $popular->pluck('name')->all(), // «من الأكثر طلبًا» في عبارة البحث (TAS-3682)
            'design' => $design, 'popular' => $design['show']['popular_row'] && ! $popCat ? $popular->all() : [], 'popularIds' => $design['badges']['popular'] ? $popular->pluck('id')->all() : [],
            'table' => $table, 'tableName' => $table ? self::tableName($table) : null, 'branch' => $branch, 'est' => $est, 'brandName' => BranchBrand::name($branch, $est), 'branchCss' => BranchBrand::css($branch), 'logo' => $logo && Storage::disk('local')->exists($logo) ? $logoUrl.'&clear=1' : null, 'shareImage' => $logoUrl, 'address' => $address,
            'closed' => $open ? null : BranchMenu::hoursText($branch), 'preview' => $layout !== null,
            'switch' => $table || $preview ? [] : (count($sib = BranchMenu::siblings($branch)) > 1 ? $sib : []),
            'retail' => ! $table && ! RestaurantOrders::branchOn($branch), 'allergens' => collect(Product::ALLERGENS)->map(fn ($a) => [__($a[0]), $a[1]])->all(),
            'menu' => $menu, 'ordering' => $ordering, 'loyalty' => Loyalty::enabled($est), 'direct' => $table && TableRequests::mode($branch) === 'auto' && ! RestaurantOrders::cashierSends($branch), 'methods' => $methods,
            // معاينة التصميم تعرض أزرار طرق الطلب في موضعها بلا طلب (TAS-3046)
            'previewWays' => $preview && ! $table ? (MenuOrdering::forMenu($branch)['methods'] ?? []) : [],
            'links' => MenuDesign::contactLinks($design, $branch->phone ?: $store?->phone, $branch->directionsUrl()),
            'contact' => $table ? null : array_filter([
                'phone' => $branch->phone ?: $store?->phone,
                'map' => $branch->directionsUrl(),
                'store' => $store?->url(),
                'address' => $address,
                // صفحة «المزيد» (TAS-3408): ساعات الدوام إن ضبطها التاجر، وسياسات المتجر إن أظهرها
                'hours' => BranchMenu::for($branch)['hours']['on'] ? BranchMenu::hoursText($branch) : null,
                'policies' => $store && SalesPolicy::for($est)['store']['show'] ? StoreDomain::route('store.policies', [$store->slug], true, $est) : null,
            ]),
            // «أعد الطلب» من إيصال طلب مرفوض أو منتهٍ (?again=<رمز الطلب>): أصنافه تعود إلى السلة
            'again' => ! $table && ! $preview && is_string($a = request()->query('again')) && preg_match('/^[A-Za-z0-9]{20}$/', $a)
                ? array_map(fn ($i) => ['product_id' => $i['product_id'] ?? null, 'quantity' => $i['quantity'] ?? 1, 'modifiers' => $i['modifiers'] ?? [], 'note' => $i['note'] ?? null],
                    TableRequest::where(['branch_id' => $branch->id, 'public_id' => $a, 'kind' => 'order'])->value('items') ?? [])
                : [],
        ]);
    }

    /** زر اللغة يحفظ الاختيار في الجلسة ثم يعود إلى الرابط النظيف (فلا يتغير رابط QR) */
    private function switchLang(Request $request, string $clean): ?RedirectResponse
    {
        if (! in_array($request->query('lang'), Locales::BASE, true)) {
            return null;
        }
        $request->session()->put('menu_lang', $request->query('lang'));

        // رابط الصنف المشارَك (TAS-3642) يبقى مفتوحًا على الصنف نفسه بعد اختيار اللغة
        return redirect($clean.(ctype_digit((string) $request->query('item')) ? '?item='.$request->query('item') : ''));
    }

    public function order(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        abort_unless(TableRequests::ordering($table->branch), 403, __('الطلب من الطاولة غير متاح. اطلب النادل.'));
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:500'], // الموزون بالكيلو بكسوره، والحدود لكل صنف في lines (TAS-2970)
            'items.*.modifiers' => ['nullable', 'array', 'max:100'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:50'],
            'notes' => ['nullable', 'string', 'max:300'],
            // رمز منطقة الجلوس بلا ترقيم (TAS-3937): الزبون يكتب مكانه ليصل إليه النادل
            'place' => [$table->open_seating ? 'required' : 'nullable', 'string', 'max:50'],
        ], [], ['items' => __('الأصناف'), 'guests' => __('عدد الأشخاص'), 'notes' => __('الملاحظة'), 'place' => __('مكانك')]);

        return response()->json(['id' => $this->requests->order($table, $data)->id], 201);
    }

    public function call(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        $data = $request->validate(['kind' => ['required', Rule::in(['waiter', 'bill'])], 'place' => [$table->open_seating ? 'required' : 'nullable', 'string', 'max:50']], [], ['place' => __('مكانك')]);

        return response()->json(['id' => $this->requests->call($table, $data['kind'], $data['place'] ?? null)->id], 201);
    }

    /** حالة طلبات هذا الجهاز (أرقامها محفوظة فيه)، وأصناف طلب الطاولة المفتوح وإجماليه */
    public function status(Request $request, string $token): JsonResponse
    {
        $table = $this->table($token);
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 30);
        // المنطقة بلا ترقيم (TAS-3937): طلب هذا الجهاز فقط (من طلباته المقبولة)، لا طلب زبون آخر في المنطقة
        $order = $table->open_seating
            ? ($ids ? RestaurantOrder::query()->where(['dining_table_id' => $table->id, 'status' => 'open'])
                ->whereIn('id', TableRequest::query()->where('dining_table_id', $table->id)->whereIn('id', $ids)->whereNotNull('restaurant_order_id')->select('restaurant_order_id'))->latest('id')->first() : null)
            : $table->openOrder;

        return response()->json([
            'requests' => $ids ? TableRequest::query()->where('dining_table_id', $table->id)->whereIn('id', $ids)->get(['id', 'public_id', 'kind', 'status'])->map->only('id', 'kind', 'status')->values() : [],
            'order' => $order ? [
                'number' => $order->number, 'total' => (float) $order->total, 'held' => (bool) $order->held,
                'items' => $this->orderLines($table->branch, $order->items ?? []),
            ] : null,
        ]);
    }

    /** «طاولة 5» تُعرض Table 5 في الإنجليزية (الاسم مخزّن بالعربية) */
    public static function tableName(DiningTable $table): string
    {
        return app()->getLocale() === 'en' ? preg_replace('/^طاولة\s*/u', 'Table ', $table->name) : $table->name;
    }

    /** الاسم مع الطابق والقسم: «T11 · الطابق الأول · العائلات» (TAS-3616) */
    public static function tableLabel(DiningTable $table): string
    {
        return implode(' · ', array_filter([self::tableName($table), $table->place()]));
    }

    /** أصناف طلب الطاولة بلغة القائمة: الطلب يحفظ الأسماء العربية (للمطبخ)، فتُترجم من القائمة بأرقام الصنف والخيار */
    private function orderLines(Branch $branch, array $items): array
    {
        $names = $opts = [];
        if (app()->getLocale() !== 'ar') {
            // خيارات الشراء (TAS-3046): كل خيار باسم الصنف واسمه
            $all = collect($this->requests->menu($branch))->pluck('items')->flatten(1)
                ->flatMap(fn ($p) => isset($p['opts']) ? array_map(fn ($o) => ['name' => $p['name'].' — '.$o['name']] + $o, $p['opts']) : [$p]);
            foreach ($all as $p) {
                $names[$p['id']] = $p['name'];
                foreach ($p['mods'] ?? [] as $g) {
                    foreach ($g['options'] as $o) {
                        $opts[$o['id']] = $o['name'];
                    }
                }
            }
        }

        // طلب المطعم يحفظ الإضافة {id,name}، وطلب المنيو أرقامها ونصها العربي في mods
        $mods = fn ($i) => array_map(fn ($m) => is_array($m) ? ($opts[$m['id'] ?? 0] ?? $m['name']) : ($opts[$m] ?? null), $i['modifiers'] ?? []);

        return array_map(fn ($i) => [
            'name' => $names[$i['product_id'] ?? 0] ?? $i['name'], 'quantity' => (float) $i['quantity'],
            'mods' => in_array(null, $m = $mods($i), true) ? ($i['mods'] ?? null) : (implode(__('، '), $m) ?: ($i['mods'] ?? null)),
            'note' => $i['note'] ?? null, 'total' => (float) ($i['total'] ?? 0),
        ], $items);
    }

    /** لغة القائمة: اختيار الزبون المحفوظ، وإلا لغة متصفحه (الإنجليزية لمن لا يفضّل العربية) */
    public static function locale(Request $request): string
    {
        $lang = $request->hasSession() ? $request->session()->get('menu_lang') : null;
        $lang = in_array($lang, Locales::BASE, true) ? $lang : ($request->getPreferredLanguage(Locales::BASE) ?: 'ar');
        app()->setLocale($lang);

        return $lang;
    }

    private function table(string $token): DiningTable
    {
        self::locale(request());
        $table = DiningTable::with('branch.establishment', 'branch.activity', 'floor', 'section')->where(['qr_token' => $token, 'is_active' => true])->firstOrFail();
        abort_unless(RestaurantOrders::branchOn($table->branch), 404);
        // رمز الوحدة يعمل ما دامت طريقتها مفعّلة بقائمة منظمة ورمزها غير موقوف (TAS-3703)
        abort_unless(in_array($table->unit_type, Seating::listTypes($table->branch), true) && Seating::qr($table->branch, $table->unit_type), 404);

        return $table;
    }
}
