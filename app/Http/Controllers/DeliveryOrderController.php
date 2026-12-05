<?php

namespace App\Http\Controllers;

use App\Delivery\DeliveryApps;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** شاشة طلبات تطبيقات التوصيل في الفرع (TAS-3065): كل المنصات في مكان واحد، والقبول والرفض والجاهزية والاستلام والإيقاف المؤقت */
class DeliveryOrderController extends Controller
{
    public function __construct(private readonly DeliveryApps $apps) {}

    public function index(Request $request): View
    {
        $branches = $this->branches($request);
        $branch = $this->branch($request, $branches);
        $tz = config('app.display_timezone');
        $from = $request->date('from') ?? Carbon::now($tz)->startOfDay();
        $to = $request->date('to') ?? Carbon::now($tz);

        return view('restaurant.delivery', $this->board($branch) + [
            'branches' => $branches, 'branch' => $branch,
            'registers' => $this->registers($branch),
            'products' => Product::query()->where(['establishment_id' => $branch->establishment_id, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'sku']),
            'report' => $this->apps->report($branch->establishment_id, $from->copy()->startOfDay()->tz(config('app.timezone')), $to->copy()->endOfDay()->tz(config('app.timezone')), $branch->id),
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
        ]);
    }

    /** تحديث الشاشة كل بضع ثوانٍ: الأعمدة الثلاثة وعدد الجديد (للتنبيه الصوتي) */
    public function feed(Request $request): JsonResponse
    {
        $branch = $this->branch($request, $this->branches($request));
        $board = $this->board($branch);

        return response()->json([
            'html' => view('restaurant.partials.delivery-board', $board + [
                'registers' => $this->registers($branch),
                'products' => Product::query()->where(['establishment_id' => $branch->establishment_id, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'sku']),
            ])->render(),
            'new' => $board['orders']->where('status', 'new')->count(),
        ]);
    }

    public function accept(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['minutes' => ['nullable', 'integer', 'min:1', 'max:240']]);
        $this->apps->accept($order, $request->user(), isset($data['minutes']) ? (int) $data['minutes'] : null);

        return $this->back($order, __('قُبل طلب :platform #:n.', ['platform' => $order->channel->label(), 'n' => $order->display_id]));
    }

    public function reject(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->apps->reject($order, $request->user(), $data['reason']);

        return $this->back($order, __('رُفض الطلب.'));
    }

    public function ready(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $this->apps->ready($order, $request->user());

        return $this->back($order, __('الطلب جاهز للاستلام.'));
    }

    public function complete(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['cash_register_id' => ['required', 'integer']]);
        $register = CashRegister::query()->where('branch_id', $order->branch_id)->findOrFail($data['cash_register_id']);
        $invoice = $this->apps->complete($order, $request->user(), $register);

        return $this->back($order, __('استلمه المندوب، وصدرت الفاتورة :n.', ['n' => $invoice->number]));
    }

    public function cancel(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        abort_unless($request->user()->can('approve'), 403, __('إلغاء طلب مقبول يحتاج إلى المدير.'));
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->apps->cancel($order, $request->user(), $data['reason']);

        return $this->back($order, __('أُلغي الطلب.'));
    }

    /** ربط صنف المنصة بصنف المنيو من بطاقة الطلب */
    public function link(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['ref' => ['required', 'string', 'max:80'], 'product_id' => ['required', 'integer']]);
        abort_unless(Product::query()->where('establishment_id', $order->establishment_id)->whereKey($data['product_id'])->exists(), 404);
        $this->apps->link($order->establishment_id, $order->platform, $data['ref'], (int) $data['product_id']);

        return $this->back($order, __('رُبط الصنف، ويُطبَّق على طلبات :platform القادمة.', ['platform' => $order->channel->label()]));
    }

    /** إيقاف استقبال الطلبات مؤقتًا من كل المنصات (أو منصة) في الفرع، و0 = استئناف */
    public function pause(Request $request): RedirectResponse
    {
        $branch = $this->branch($request, $this->branches($request));
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:0', 'max:1440'], 'channel' => ['nullable', 'integer']]);
        $channels = $this->apps->pause($branch, (int) $data['minutes'] ?: null, $data['channel'] ?? null);
        $failed = $channels->filter(fn ($c) => $c->last_error && $c->wasChanged('last_error'));

        return redirect()->route('restaurant.delivery.index', ['branch' => $branch->id])
            ->with($failed->isEmpty() ? 'status' : 'warning', ((int) $data['minutes'] ? __('أُوقف استقبال الطلبات :m دقيقة.', ['m' => $data['minutes']]) : __('عاد استقبال الطلبات.'))
                .($failed->isNotEmpty() ? ' '.__('تعذّر إبلاغ: :p', ['p' => $failed->map->label()->join('، ')]) : ''));
    }

    /** @return array{orders: Collection, channels: Collection} */
    private function board(Branch $branch): array
    {
        return [
            'orders' => DeliveryOrder::query()->with('channel')->where('branch_id', $branch->id)
                ->where(fn ($q) => $q->whereIn('status', DeliveryOrder::LIVE)->orWhere('updated_at', '>=', now()->subMinutes(30)))
                ->orderBy('created_at')->limit(200)->get(),
            'channels' => DeliveryChannel::query()->where(['branch_id' => $branch->id, 'is_active' => true])->orderBy('platform')->get(),
        ];
    }

    /** صناديق الفرع، وما عليه وردية مفتوحة أولًا (الفاتورة تحتاج وردية) */
    private function registers(Branch $branch): Collection
    {
        return CashRegister::query()->with('openSession')->where('branch_id', $branch->id)->orderBy('id')->get(['id', 'name'])
            ->sortByDesc(fn ($r) => (bool) $r->openSession)->values();
    }

    private function back(DeliveryOrder $order, string $message): RedirectResponse
    {
        $warn = $order->fresh()->sync_error;

        return redirect()->route('restaurant.delivery.index', ['branch' => $order->branch_id])
            ->with($warn ? 'warning' : 'status', $message.($warn ? ' '.__('تعذّر إبلاغ المنصة: :e', ['e' => $warn]) : ''));
    }

    private function own(Request $request, DeliveryOrder $order): void
    {
        abort_unless($request->user()->can('sell') && $order->establishment_id === $request->user()->establishment_id && $request->user()->canAccessBranch($order->branch_id), 404);
    }

    private function branches(Request $request): Collection
    {
        abort_unless($request->user()->can('sell'), 403);

        return Branch::query()->where('establishment_id', $request->user()->establishment_id)->whereIn('id', $request->user()->branchIds())->orderBy('name')->get(['id', 'public_id', 'name', 'establishment_id']);
    }

    private function branch(Request $request, Collection $branches): Branch
    {
        $id = $request->integer('branch');

        return $branches->firstWhere('id', $id)
            ?? $branches->first(fn ($b) => DeliveryChannel::query()->where('branch_id', $b->id)->exists())
            ?? $branches->first() ?? abort(404);
    }
}
