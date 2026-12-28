<?php

namespace App\Http\Controllers\Api;

use App\Payments\Terminals\TerminalManager;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PosController as WebPos;
use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\PaymentTerminal;
use App\Models\PayRequest;
use App\Models\Printer;
use App\Models\Promotion;
use App\Models\RegisterSession;
use App\Services\OnlineOrderService;
use App\Services\PosDiagnostics;
use App\Services\PosPayLinks;
use App\Services\Promotions;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Support\DevicePrint;
use App\Support\SalesPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * جهاز الكاشير في تطبيق الموظف (TAS-3284): البيع المباشر من الصندوق، وفواتير الوردية وإعادة طباعتها، وفتح الوردية وإغلاقها،
 * وروابط الطباعة على طابعة الجهاز (DevicePrint). البيع وفواتير الصندوق هي نفسها في نقطة البيع على الموقع (PosController).
 */
class PosController extends Controller
{
    /** البيع: حقول نقطة البيع نفسها (PosController::saleRules)، والرد بيانات الفاتورة ورابط طباعتها على الجهاز */
    public function sell(Request $request, SaleService $sales): JsonResponse
    {
        $response = app(WebPos::class)->store($request, $sales);
        $data = $response->getData(true);
        if (! empty($data['id']) && ($invoice = Invoice::where('establishment_id', $request->user()->establishment_id)->find($data['id']))) {
            $data['key'] = $invoice->public_id;
            $data['print'] = DevicePrint::payload($request->user(), 'invoice', $invoice);
        }

        return response()->json($data, $response->getStatusCode());
    }

    /** إجمالي السلة كما ستصدر به الفاتورة (قائمة أسعار العميل والعروض والضريبة) قبل الدفع، بلا حفظ */
    public function total(Request $request, SaleService $sales): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $rules = WebPos::saleRules();
        $data = $request->validate(array_filter($rules, fn ($k) => in_array(strtok($k, '.'), ['cash_register_id', 'party_id', 'promo_code', 'items'], true), ARRAY_FILTER_USE_KEY));
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        // المعاينة تمر بالتحقق من الدفعات: نقد يغطي أي إجمالي (الزائد باقٍ للعميل) فلا يُرفض قبل حساب الإجمالي
        $pay = ['payments' => [['method' => 'cash', 'amount' => 9999999]], 'enforce_discount_limit' => true];
        $invoice = $sales->create($register, $data + $pay, $request->user(), ['preview' => true]);

        // أجهزة الشبكة في فرع الصندوق لاختيار جهاز الدفعة (الدفع بالشبكة يحتاجه). المربوطة آليًا تُدار من نقطة البيع على الموقع،
        // إلا نير باي (TAS-4030): يقرأ البطاقة على الجوال نفسه، فيظهر بعلامة softpos ليفتح التطبيق العملية قبل البيع
        $manager = app(TerminalManager::class);
        $terminals = PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (PaymentTerminal $t) => ! $t->isIntegrated() || $manager->runsOnApp($t))
            ->filter(fn (PaymentTerminal $t) => ! $t->cash_register_id || $t->cash_register_id === $register->id || ! $t->isIntegrated())
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name] + ($manager->runsOnApp($t) ? ['softpos' => $t->driver, 'tid' => $t->terminal_id] : []))->values();

        // كود الخصم (TAS-3702): اسمه وخصمه في السلة وخصم كل سطر بترتيب الأصناف، ليعرضه التطبيق كما ستصدر الفاتورة
        $code = Promotions::normalize($data['promo_code'] ?? null);
        $promo = $code ? Promotion::where('establishment_id', $register->branch->establishment_id)->where('code', $code)->first() : null;
        $promo = $promo ? ['code' => $promo->code, 'name' => $promo->name, 'summary' => $promo->summary(), 'invoice' => $promo->isOrder(),
            'discount' => round((float) $invoice->items->where('promotion_id', $promo->id)->sum('promotion_discount'), 2),
            'lines' => $invoice->items->map(fn ($i) => $i->promotion_id === $promo->id ? round((float) $i->promotion_discount, 2) : 0.0)->values()] : null;

        return response()->json(['data' => ['total' => round((float) $invoice->total, 2), 'vat' => round((float) $invoice->vat, 2), 'terminals' => $terminals, 'promo' => $promo,
            // رابط الدفع كما في نقطة البيع على الموقع (TAS-3306): الطرق والصلاحية ووسائل الإرسال، أو null بلا دفع إلكتروني مفعّل
            'pay_link' => app(PosPayLinks::class)->forPos($register),
            // طرق التحويل كما في نافذة الدفع على الموقع (TAS-3695): البنوك والمحافظ وتابي وتمارا وتطبيقات التوصيل، والحقول المطلوبة لكل منها
            'accounts' => WebPos::payAccounts($request->user())->values()]]);
    }

    /** حالة رابط الدفع حتى يُدفع (TAS-3306)، ومعها رابط طباعة الفاتورة على الجهاز بعد صدورها */
    public function payLink(Request $request, PayRequest $payRequest): JsonResponse
    {
        return $this->withPrint($request, app(WebPos::class)->payLinkStatus($request, $payRequest));
    }

    /** إعادة إرسال الرابط أو إرساله بوسيلة أخرى (واتساب، رسالة نصية، QR، نسخ) */
    public function payLinkSend(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        return $this->withPrint($request, app(WebPos::class)->payLinkSend($request, $payRequest, $links));
    }

    /** إلغاء رابط لم يُدفع: لا فاتورة ولا أثر */
    public function payLinkCancel(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        return $this->withPrint($request, app(WebPos::class)->payLinkCancel($request, $payRequest, $links));
    }

    /** تغيير صلاحية رابط مفتوح */
    public function payLinkExpiry(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        return $this->withPrint($request, app(WebPos::class)->payLinkExpiry($request, $payRequest, $links));
    }

    /** الفاتورة الصادرة من الرابط تأخذ مفتاحها ورابط طباعتها على الجهاز كما في البيع المباشر */
    private function withPrint(Request $request, JsonResponse $response): JsonResponse
    {
        $data = $response->getData(true);
        $id = $data['invoice']['id'] ?? null;
        if ($id && ($invoice = Invoice::where('establishment_id', $request->user()->establishment_id)->find($id))) {
            $data['invoice']['key'] = $invoice->public_id;
            $data['invoice']['print'] = DevicePrint::payload($request->user(), 'invoice', $invoice);
        }

        return response()->json($data, $response->getStatusCode());
    }

    /** فواتير الصندوق: الوردية الحالية (الافتراضي) أو اليوم أو الصندوق كله، والبحث برقم الفاتورة أو العميل */
    public function invoices(Request $request): JsonResponse
    {
        return app(WebPos::class)->invoices($request);
    }

    /** تبويبات «طلبات المتجر» في وضع البيع بالتطبيق (TAS-3840)، بترتيب صفحة طلبات المتجر في الموقع */
    public const STORE_TABS = ['active' => 'المفتوحة', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

    /**
     * طلبات المتجر الإلكتروني في «طلباتي» بالتطبيق (TAS-3840): طلبات فروع الموظف كما في صفحتها بالموقع (بلا ما لم يكتمل دفعه)،
     * ولكل طلب مفتاح الطباعة على الجهاز (الفاتورة بعد إصدارها، وقائمة التجهيز، والبوليصة بعد إنشائها) ورابط صفحته
     */
    public function storeOrders(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $data = $request->validate([
            'tab' => ['nullable', 'in:'.implode(',', array_keys(self::STORE_TABS))],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $tab = $data['tab'] ?? 'active';
        $base = OnlineOrder::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->whereNotIn('status', OnlineOrder::UNPAID);
        $counts = (clone $base)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $query = (clone $base)->with('items:id,online_order_id,quantity', 'invoice:id,public_id,number', 'carrier:id,code,label')
            ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['new', ...OnlineOrder::HOLDING]), fn ($q) => $q->where('status', $tab));
        if ($q = trim((string) ($data['q'] ?? ''))) {
            $query->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('customer_name', 'like', "%{$q}%")
                ->orWhere('customer_phone', 'like', '%'.(OnlineOrderService::phone($q) ?? $q).'%'));
        }
        // المفتوحة: الجديد أولًا ثم الأقدم، والمنتهية: الأحدث
        $tab === 'active'
            ? $query->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'accepted' THEN 1 WHEN 'ready' THEN 2 ELSE 3 END")->oldest('id')
            : $query->latest('updated_at')->latest('id');
        $per = 25;
        $page = (int) ($data['page'] ?? 1);
        $rows = $query->skip(($page - 1) * $per)->take($per + 1)->get();
        $tz = config('app.display_timezone');

        return response()->json([
            'tabs' => collect(self::STORE_TABS)->map(fn ($label, $key) => [
                'key' => $key, 'label' => __($label),
                'count' => (int) ($key === 'active' ? $counts->only(['new', ...OnlineOrder::HOLDING])->sum() : ($counts[$key] ?? 0)),
            ])->values(),
            'items' => $rows->take($per)->map(fn (OnlineOrder $o) => [
                'key' => $o->public_id,
                'number' => $o->number,
                'status' => $o->status,
                'status_label' => $o->statusLabel(),
                'fulfilment' => __(OnlineOrder::FULFILMENTS[$o->fulfilment] ?? $o->fulfilment),
                'customer' => $o->customer_name,
                'phone' => $o->customer_phone,
                'items' => (float) $o->items->sum('quantity'),
                'total' => round((float) $o->total, 2),
                'date' => $o->created_at->timezone($tz)->format('Y-m-d'),
                'time' => $o->created_at->timezone($tz)->format('H:i'),
                'invoice' => $o->invoice ? ['key' => $o->invoice->public_id, 'number' => $o->invoice->number] : null,
                'awb' => $o->awb,
                'carrier' => $o->carrier?->displayName(),
                'url' => route('online-orders.show', $o),
            ])->values(),
            'more' => $rows->count() > $per,
            'page' => $page,
        ]);
    }

    /** رابط طباعة على الجهاز: invoice (وcopy=reprint لإعادة الطباعة)، وgift-card، وkitchen، وsession، وtest (الصندوق) */
    public function print(Request $request, string $kind, string $key): JsonResponse
    {
        abort_unless(isset(DevicePrint::KINDS[$kind]), 404);
        $user = $request->user();
        $est = $user->establishment_id;
        $model = match ($kind) {
            'invoice' => Invoice::where('establishment_id', $est)->where('public_id', $key)->first(),
            'gift-card' => GiftCard::where('establishment_id', $est)->where('public_id', $key)->first(),
            'kitchen' => ($t = KitchenTicket::where('public_id', $key)->first()) && $user->canAccessBranch($t->branch_id) ? $t : null,
            'session' => ($s = RegisterSession::with('cashRegister')->where('public_id', $key)->first()) && $user->canAccessBranch($s->cashRegister?->branch_id) ? $s : null,
            'test' => CashRegister::forUser($user)->where('public_id', $key)->first(),
            // طلب المتجر (TAS-3779): بصلاحية البيع في فرع الطلب كما في صفحته، والبوليصة بعد إنشائها
            'pick-list', 'waybill' => ($o = OnlineOrder::where('establishment_id', $est)->where('public_id', $key)->first())
                && $user->can('sell') && $user->canAccessBranch($o->branch_id) && ($kind === 'pick-list' || $o->awb) ? $o : null,
        };
        abort_unless($model, 404);
        $copy = $kind === 'invoice' && $request->query('copy') === 'reprint' ? 'reprint' : null;

        return response()->json(['data' => DevicePrint::payload($user, $kind, $model, ['copy' => $copy], DevicePrint::size($kind, $request->query('size')))]);
    }

    /** طابعات الشبكة الفعّالة في فروع المستخدم (TAS-3385): يختار منها الجهاز طابعته ويطبع عليها مباشرة (ESC/POS) */
    public function printers(Request $request): JsonResponse
    {
        $printers = Printer::forUser($request->user())->with('branch:id,name')
            ->where('is_active', true)->where('connection', 'network')->whereNotNull('host')
            ->orderBy('name')->get();

        return response()->json(['data' => $printers->map(fn (Printer $p) => [
            'id' => $p->id, 'name' => $p->name, 'host' => $p->host, 'port' => $p->port ?: 9100,
            'paper' => $p->paper, 'branch' => $p->branch?->name,
        ])->values()]);
    }

    /**
     * «الأجهزة والربط» في تطبيق الموظف (TAS-3715): ما يعرفه الخادم عن الصندوق (الوردية، وأجهزة الشبكة، والمطبخ، وشاشات العميل)،
     * ووقت الخادم ليقيس الجهاز سرعة الرد. الطابعة والمزامنة والشاشة الثانية يفحصها الجهاز نفسه
     */
    public function diagnostics(Request $request, PosDiagnostics $diagnostics): JsonResponse
    {
        $data = $request->validate(['register' => ['required', 'integer']]);
        $register = CashRegister::forUser($request->user())->findOrFail($data['register']);

        return response()->json(['data' => $diagnostics->for($register, $request->user()) + ['server_time' => now()->toIso8601String()]]);
    }

    /** وردية الصندوق المفتوحة وملخصها (النقد المتوقع والمبيعات والمرتجعات)، أو null إن كان مغلقًا */
    public function session(Request $request, int $register, RegisterSessionService $sessions): JsonResponse
    {
        $reg = CashRegister::with('openSession.opener:id,name', 'openSession.cashRegister', 'branch.establishment')->forUser($request->user())->findOrFail($register);
        $s = $reg->openSession;
        $summary = $s ? $sessions->summary($s) : null;

        return response()->json(['data' => [
            'register' => ['id' => $reg->id, 'key' => $reg->public_id, 'name' => $reg->name],
            'session' => $s ? $this->sessionRow($s) + [
                'summary' => $summary,
                // أجهزة الشبكة التي يُدخل الكاشير إجمالي تسويتها عند الإغلاق
                'terminals' => $sessions->terminalsFor($s, $summary)->map(fn ($t) => [
                    'id' => $t->id, 'name' => $t->name, 'tid' => $t->terminal_id,
                    'expected' => round(collect($summary['terminals'])->where('id', $t->id)->sum(fn ($x) => $x['in'] - $x['out']), 2),
                ])->values(),
            ] : null,
            'can_open' => $request->user()->can('open-registers') && $request->user()->canUseRegister($reg),
            // عدّ النقد بالفئات (TAS-3705): الفئات دائمًا متاحة، وإجبارية إن فرضها التاجر
            'denominations' => RegisterSessionService::DENOMINATIONS,
            'count_denominations' => SalesPolicy::for($reg->branch->establishment)['pos']['shift_denominations'],
        ]]);
    }

    public function open(Request $request, int $register, RegisterSessionService $sessions): JsonResponse
    {
        $user = $request->user();
        $reg = CashRegister::forUser($user)->findOrFail($register);
        abort_unless($user->can('open-registers') && $user->canUseRegister($reg), 403, __('فتح الصناديق يحتاج صلاحية «فتح الصناديق وإغلاقها».'));
        $data = $request->validate(['opening_cash' => ['required', 'numeric', 'min:0', 'max:9999999']], [], ['opening_cash' => __('العهدة النقدية')]);
        if ($reg->openSession) {
            throw ValidationException::withMessages(['opening_cash' => __('الوردية مفتوحة على هذا الصندوق.')]);
        }
        $s = $sessions->open($reg, (float) $data['opening_cash'], $user);

        return response()->json(['data' => $this->sessionRow($s)], 201);
    }

    /** إغلاق الوردية بالنقد المعدود، والرد الفرق ورابط تقرير الإغلاق لطابعة الجهاز */
    public function close(Request $request, string $session, RegisterSessionService $sessions): JsonResponse
    {
        $user = $request->user();
        $s = RegisterSession::with('cashRegister')->where('public_id', $session)->firstOrFail();
        abort_unless($user->canAccessBranch($s->cashRegister->branch_id), 404);
        abort_unless($user->can('open-registers'), 403, __('إغلاق الصناديق يحتاج صلاحية «فتح الصناديق وإغلاقها».'));
        $data = $request->validate([
            'counted_cash' => ['required_without:denominations', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'denominations' => ['nullable', 'array'], 'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'terminals' => ['nullable', 'array'], 'terminals.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['counted_cash' => __('النقد المعدود')]);
        if (! $s->isOpen()) {
            throw ValidationException::withMessages(['counted_cash' => __('الوردية مغلقة.')]);
        }
        $denoms = $sessions->assertCount($s, $data);
        $s = $sessions->close($s, (float) ($data['counted_cash'] ?? 0), $user, $data['notes'] ?? null, $denoms, $data['terminals'] ?? []);

        return response()->json(['data' => $this->sessionRow($s) + [
            'number' => $s->zNumber(),
            'counted_cash' => (float) $s->counted_cash,
            'expected_cash' => (float) $s->expected_cash,
            'difference' => round((float) ($s->totals['difference'] ?? 0), 2),
            'print' => DevicePrint::payload($user, 'session', $s),
        ]]);
    }

    private function sessionRow(RegisterSession $s): array
    {
        $tz = config('app.display_timezone');

        return [
            'key' => $s->public_id,
            'opened_at' => $s->opened_at?->timezone($tz)->format('Y-m-d H:i'),
            'closed_at' => $s->closed_at?->timezone($tz)->format('Y-m-d H:i'),
            'opened_by' => $s->opener?->name,
            'opening_cash' => (float) $s->opening_cash,
        ];
    }
}
