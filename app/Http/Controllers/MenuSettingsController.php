<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\TableRequest;
use App\Services\MenuOrdering;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
}
