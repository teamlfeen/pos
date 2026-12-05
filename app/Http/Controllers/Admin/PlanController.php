<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الباقات وأسعارها وحدودها ومزاياها كما تظهر في صفحة الأسعار */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans', ['plans' => Plan::withCount('subscriptions')->orderBy('sort')->orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));

        return back()->with('status', __('تمت إضافة الباقة «:name».', ['name' => $plan->name]));
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));

        return back()->with('status', __('تم تحديث الباقة «:name».', ['name' => $plan->name]));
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
        ], [], ['code' => __('الرمز'), 'name' => __('الاسم'), 'price_monthly' => __('السعر الشهري'), 'price_yearly' => __('السعر السنوي'), 'price_biennial' => __('سعر السنتين'), 'name_en' => __('الاسم بالإنجليزية'), 'tagline_en' => __('الوصف بالإنجليزية'), 'features_en' => __('المزايا بالإنجليزية')]);
        foreach (['features', 'features_en'] as $key) {
            $data[$key] = array_values(array_filter(array_map('trim', preg_split('/\R/', $data[$key] ?? ''))));
        }
        $data['features_en'] = $data['features_en'] ?: null;
        $data['sort'] ??= 0;
        $data['price_biennial'] ??= 0; // 0 = لا تُعرض مدة السنتين
        $data['is_active'] = $request->boolean('is_active');
        $data['is_featured'] = $request->boolean('is_featured');

        return $data;
    }
}
