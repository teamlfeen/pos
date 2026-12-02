<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\TableRequest;
use App\Services\BranchMenu;
use App\Services\MenuOrdering;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * صفحة «المنيو الإلكتروني»: رابط قائمة كل فرع ورمزها، وطرق الطلب منها (محلي، استلام، من السيارة، توصيل) بشروط كل طريقة.
 * المنشأة بلا نشاط مطعم ترى كيف تُفعّله بدل أن تختفي الصفحة.
 */
class MenuSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $est = $user->establishment;
        $branches = Branch::with('activity:id,mode')->where(['establishment_id' => $est->id, 'is_active' => true])->whereIn('id', $user->branchIds())->orderBy('name')->get();
        $food = $branches->filter(fn ($b) => $b->activity?->mode === 'restaurant')->values();
        $branchId = $request->integer('branch') ?: $food->first()?->id;
        $branch = $food->firstWhere('id', $branchId) ?? $food->first();

        return view('settings.menu', [
            'addon' => Addons::on($est, 'restaurant'), 'branches' => $food, 'branch' => $branch,
            'settings' => $branch ? MenuOrdering::settings($branch) : null,
            'tables' => $branch ? $branch->diningTables()->where('is_active', true)->count() : 0,
            'today' => $branch ? TableRequest::query()->where('branch_id', $branch->id)->whereNotNull('service')->where('created_at', '>=', now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone')))
                ->selectRaw('service, COUNT(*) as n')->groupBy('service')->pluck('n', 'service')->map(fn ($n) => (int) $n)->all() : [],
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $user = $request->user();
        abort_unless($branch->establishment_id === $user->establishment_id && $user->branchIds()->contains($branch->id), 404);
        $data = $request->validate(MenuOrdering::rules(), [], [
            'ordering.delivery.fee' => __('رسوم التوصيل'), 'ordering.delivery.min' => __('الحد الأدنى للطلب'), 'ordering.delivery.area' => __('منطقة التوصيل'),
        ]);
        MenuOrdering::save($branch, $data['ordering'] ?? []);
        $on = MenuOrdering::enabled($branch->refresh());

        return redirect()->route('menu-settings.index', ['branch' => $branch->id])->with('status', $on
            ? __('حُفظت طرق الطلب في منيو «:b»: :m.', ['b' => $branch->name, 'm' => implode(__('، '), array_map(fn ($m) => __(MenuOrdering::METHODS[$m]), $on))])
            : __('حُفظت إعدادات منيو «:b». المنيو للعرض فقط حتى تفعّل طريقة طلب.', ['b' => $branch->name]));
    }

    /**
     * أقسام المنيو ومنتجاته (TAS-2947): المنيو الافتراضي (?branch=default) يتبعه كل فرع بلا تخصيص،
     * أو منيو خاص بفرع: إخفاء أقسام ومنتجات، وترتيب الأقسام، وسعر الفرع، وساعات الطلب.
     */
    public function layout(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = $this->menuBranches($request);
        $branch = $request->query('branch') === 'default' ? null : ($branches->firstWhere('id', $request->integer('branch')) ?? null);

        $layout = $branch ? BranchMenu::for($branch) : BranchMenu::defaults($est);
        // الأقسام بترتيب المنيو، وغير المرتب بعدها بترتيبه العام، و«أخرى» آخرًا
        $rank = array_flip($layout['order']);
        $rows = collect(BranchMenu::editor($est, $branch))->values()->sortBy(fn ($r, $i) => [$r['id'] === null ? 1 : 0, $rank[$r['id']] ?? PHP_INT_MAX, $i])->values()->all();

        return view('settings.menu-layout', [
            'branches' => $branches, 'branch' => $branch, 'custom' => $branch ? BranchMenu::custom($branch) : true,
            'layout' => $layout,
            'rows' => $rows,
            'following' => $branches->filter(fn ($b) => ! BranchMenu::custom($b))->pluck('id')->all(),
        ]);
    }

    public function saveLayout(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branch = $this->target($request);
        [$layout, $prices] = $this->layoutInput($request);
        $follow = $branch && $request->input('mode') === 'default';
        BranchMenu::save($est, $branch, $layout, $follow);
        if ($branch && ! $follow) {
            BranchMenu::savePrices($branch, $prices);
        }

        return redirect()->route('menu-settings.layout', ['branch' => $branch?->id ?? 'default'])->with('status', match (true) {
            ! $branch => __('حُفظ المنيو الافتراضي، ويتبعه كل فرع بلا منيو خاص.'),
            $follow => __('صار منيو «:b» يتبع المنيو الافتراضي.', ['b' => $branch->name]),
            default => __('حُفظ منيو «:b».', ['b' => $branch->name]),
        });
    }

    /** معاينة الإعداد قبل الحفظ: المنيو العام بالإعداد المرسل، بلا طلب */
    public function previewLayout(Request $request, TableMenuController $menu): View
    {
        $branch = $this->target($request) ?? $this->menuBranches($request)->first() ?? abort(404);
        [$layout] = $this->layoutInput($request);
        if ($request->input('mode') === 'default' && $this->target($request)) {
            $layout = BranchMenu::defaults($request->user()->establishment);
        }

        return $menu->render($branch, null, $layout);
    }

    /** نسخ إعداد المنيو (الافتراضي أو فرع) إلى فرع آخر أو إلى الافتراضي، مع أسعار الفرع */
    public function copyLayout(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branches = $this->menuBranches($request);
        $ids = $branches->pluck('id')->map(fn ($id) => (string) $id)->push('default')->all();
        $data = $request->validate(['from' => ['required', Rule::in($ids)], 'to' => ['required', Rule::in($ids), 'different:from']], [], ['from' => __('المصدر'), 'to' => __('الوجهة')]);
        $from = $data['from'] === 'default' ? null : $branches->firstWhere('id', (int) $data['from']);
        $to = $data['to'] === 'default' ? null : $branches->firstWhere('id', (int) $data['to']);
        BranchMenu::save($est, $to, $from ? BranchMenu::for($from) : BranchMenu::defaults($est));
        if ($from && $to) {
            $prices = \App\Models\ProductBranchPrice::query()->where('branch_id', $from->id)->whereNull('product_unit_id')->pluck('price', 'product_id')->all();
            $old = \App\Models\ProductBranchPrice::query()->where('branch_id', $to->id)->whereNull('product_unit_id')->pluck('product_id')->all();
            BranchMenu::savePrices($to, array_fill_keys($old, null) + $prices);
        }

        return redirect()->route('menu-settings.layout', ['branch' => $to?->id ?? 'default'])->with('status', __('نُسخ منيو «:from» إلى «:to».', [
            'from' => $from?->name ?? __('المنيو الافتراضي'), 'to' => $to?->name ?? __('المنيو الافتراضي'),
        ]));
    }

    /** @return Collection<int, Branch> فروع المستخدم التي نشاطها مطعم */
    private function menuBranches(Request $request): Collection
    {
        $user = $request->user();

        return Branch::with('activity:id,mode')->where(['establishment_id' => $user->establishment_id, 'is_active' => true])->whereIn('id', $user->branchIds())->orderBy('name')->get()
            ->filter(fn ($b) => $b->activity?->mode === 'restaurant')->values();
    }

    /** الفرع الهدف من الحقل branch (فارغ أو default = المنيو الافتراضي) */
    private function target(Request $request): ?Branch
    {
        $v = (string) $request->input('branch');
        if ($v === '' || $v === 'default') {
            return null;
        }

        return $this->menuBranches($request)->firstWhere('id', (int) $v) ?? abort(404);
    }

    /** @return array{0: array, 1: array<int, ?string>} الإعداد من النموذج: المعروض = ما عُلّم، والمخفي ما سواه */
    private function layoutInput(Request $request): array
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['default', 'custom'])],
            'cats' => ['array'], 'cats.*' => ['integer'],
            'products' => ['array'], 'products.*' => ['integer'],
            'order' => ['array'], 'order.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'price' => ['array'], 'price.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'hours.on' => ['nullable', 'boolean'],
            'hours.from' => ['nullable', 'date_format:H:i'], 'hours.to' => ['nullable', 'date_format:H:i', 'different:hours.from'],
            'hours.days' => ['array', 'required_if:hours.on,1'], 'hours.days.*' => ['integer', 'between:0,6'],
        ], [], ['hours.from' => __('من'), 'hours.to' => __('إلى'), 'hours.days' => __('أيام الطلب')]);
        $rows = collect(BranchMenu::editor($est, null));
        $allCats = $rows->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        $allProducts = $rows->pluck('products')->flatten(1)->pluck('id')->all();
        $order = collect($data['order'] ?? [])->filter(fn ($v, $k) => in_array((int) $k, $allCats, true))->map(fn ($v) => (int) $v)->sort()->keys()->map(fn ($k) => (int) $k)->all();

        return [[
            'hidden_categories' => array_values(array_diff($allCats, array_map('intval', $data['cats'] ?? []))),
            'hidden_products' => array_values(array_diff($allProducts, array_map('intval', $data['products'] ?? []))),
            'order' => $order,
            'hours' => ['on' => (bool) ($data['hours']['on'] ?? false), 'from' => $data['hours']['from'] ?? null, 'to' => $data['hours']['to'] ?? null, 'days' => $data['hours']['days'] ?? []],
        ], array_intersect_key((array) ($data['price'] ?? []), array_flip($allProducts))];
    }
}
