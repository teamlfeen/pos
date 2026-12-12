<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanPriceChange;
use App\Platform\PlanPricing;
use App\Support\ActivityCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الباقات وأسعارها وحدودها ومزاياها كما تظهر في صفحة الأسعار */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans', [
            'plans' => Plan::withCount('subscriptions')->orderBy('sort')->orderBy('id')->get(),
            'sectors' => ActivityCatalog::SECTORS,
            'changes' => PlanPriceChange::query()->with(['plan', 'admin'])->latest('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));

        return back()->with('status', __('تمت إضافة الباقة «:name».', ['name' => $plan->name]));
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $before = $this->priceList($plan);
        $plan->update($this->validated($request, $plan));
        $after = $this->priceList($plan->refresh());
        $diff = [];
        foreach ($after + $before as $key => $_) {
            if (($before[$key][1] ?? 0.0) !== ($after[$key][1] ?? 0.0)) {
                $diff[] = ['label' => ($after[$key] ?? $before[$key])[0], 'from' => $before[$key][1] ?? 0.0, 'to' => $after[$key][1] ?? 0.0];
            }
        }
        if (! $diff) {
            return back()->with('status', __('تم تحديث الباقة «:name».', ['name' => $plan->name]));
        }
        // سجل التغيير، ثم إشعار من يتغير سعرهم (يبقى سعرهم حتى موعد معلن)
        $change = PlanPriceChange::create(['plan_id' => $plan->id, 'platform_admin_id' => auth('platform')->id(), 'changes' => $diff]);
        $n = PlanPricing::announce($plan, $change);

        return back()->with('status', __('تم تحديث الباقة «:name».', ['name' => $plan->name]).' '.trans_choice('{0} لا يتغير سعر أي مشترك حالي.|{1} أُشعر مشترك واحد بالسعر الجديد.|{2} أُشعر مشتركان بالسعر الجديد.|[3,10] أُشعر :count مشتركين بالسعر الجديد.|[11,*] أُشعر :count مشتركًا بالسعر الجديد.', $n));
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:30', Rule::unique('plans', 'code')->ignore($plan)],
            'name' => ['required', 'string', 'max:60'],
            'name_en' => ['nullable', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'tagline_en' => ['nullable', 'string', 'max:160'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'price_yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'price_biennial' => ['nullable', 'numeric', 'min:0', 'max:2000000'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_registers' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'features' => ['nullable', 'string', 'max:4000'],
            'features_en' => ['nullable', 'string', 'max:4000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'sector_prices' => ['nullable', 'array'],
            'sector_prices.*' => ['array'],
            'sector_prices.*.*' => ['nullable', 'numeric', 'min:0', 'max:2000000'],
            'extra_activity_monthly' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'extra_activity_yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'extra_activity_biennial' => ['nullable', 'numeric', 'min:0', 'max:2000000'],
        ], [], ['code' => __('الرمز'), 'name' => __('الاسم'), 'price_monthly' => __('السعر الشهري'), 'price_yearly' => __('السعر السنوي'), 'price_biennial' => __('سعر السنتين'), 'name_en' => __('الاسم بالإنجليزية'), 'tagline_en' => __('الوصف بالإنجليزية'), 'features_en' => __('المزايا بالإنجليزية'), 'sector_prices.*.*' => __('سعر الفئة'), 'extra_activity_monthly' => __('سعر النشاط الإضافي')]);
        foreach (['features', 'features_en'] as $key) {
            $data[$key] = array_values(array_filter(array_map('trim', preg_split('/\R/u', $data[$key] ?? ''))));
        }
        $data['features_en'] = $data['features_en'] ?: null;
        $data['sort'] ??= 0;
        $data['price_biennial'] ??= 0; // 0 = لا تُعرض مدة السنتين
        // أسعار الفئات: الفئات المعروفة والمدد فقط، والفارغ أو الصفر = سعر الباقة
        $sectors = [];
        foreach ((array) ($data['sector_prices'] ?? []) as $sector => $row) {
            foreach (array_keys(Plan::CYCLE_MONTHS) as $c) {
                if (isset(ActivityCatalog::SECTORS[$sector]) && (float) ($row[$c] ?? 0) > 0) {
                    $sectors[$sector][$c] = round((float) $row[$c], 2);
                }
            }
        }
        $data['sector_prices'] = $sectors ?: null;
        foreach (array_keys(Plan::CYCLE_MONTHS) as $c) {
            $data['extra_activity_'.$c] = (float) ($data['extra_activity_'.$c] ?? 0);
        }
        $data['is_active'] = $request->boolean('is_active');
        $data['is_featured'] = $request->boolean('is_featured');

        return $data;
    }

    /** الأسعار المقارنة في سجل التغييرات: {مفتاح: [الوصف، السعر]} */
    private function priceList(Plan $plan): array
    {
        $out = [];
        foreach (Plan::CYCLE_MONTHS as $c => $_) {
            $cycle = \App\Models\Subscription::CYCLES[$c];
            $out['plan.'.$c] = ['سعر الباقة — '.$cycle, $plan->price($c)];
            $out['extra.'.$c] = ['النشاط الإضافي — '.$cycle, PlanPricing::extraUnit($plan, $c)];
            foreach (ActivityCatalog::SECTORS as $sector => $s) {
                if (($p = PlanPricing::sectorPrice($plan, $sector, $c)) !== null) {
                    $out[$sector.'.'.$c] = [$s['label'].' — '.$cycle, $p];
                }
            }
        }

        return $out;
    }
}
