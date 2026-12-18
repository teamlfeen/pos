<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\GymPlan;
use App\Services\GymMemberships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** باقات النادي الرياضي وإعداداته (TAS-3615): كل باقة صنف خدمة يُباع من نقطة البيع وبوابة المشتركين */
class GymPlanController extends Controller
{
    public function __construct(private readonly GymMemberships $gym) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $today = GymMemberships::today()->toDateString();

        return view('gym.plans', [
            'plans' => GymPlan::withCount(['memberships', 'memberships as active_count' => fn ($q) => $q->where('status', 'active')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)])
                ->with('product')->where('establishment_id', $est->id)->orderBy('category')->orderBy('sort')->orderBy('id')->get(),
            'categories' => GymPlan::where('establishment_id', $est->id)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'branches' => Branch::where('establishment_id', $est->id)->orderBy('id')->get(['id', 'name']),
            'settings' => GymMemberships::settings($est), 'est' => $est,
        ]);
    }

    private function data(Request $request): array
    {
        $est = $request->user()->establishment_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'category_en' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', Rule::in(array_keys(GymPlan::GENDERS))],
            'period' => ['required', 'integer', 'min:1', 'max:730'],
            'period_unit' => ['required', Rule::in(array_keys(GymPlan::UNITS))],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'visits' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'freeze_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'freeze_times' => ['nullable', 'integer', 'min:0', 'max:20'],
            'pt_sessions' => ['nullable', 'integer', 'min:0', 'max:500'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->where('establishment_id', $est)],
            'description' => ['nullable', 'string', 'max:500'],
            'description_en' => ['nullable', 'string', 'max:500'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'online' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'category' => ($data['category'] ?? null) ?: null, 'freeze_days' => (int) ($data['freeze_days'] ?? 0), 'freeze_times' => (int) ($data['freeze_times'] ?? 0),
            'pt_sessions' => (int) ($data['pt_sessions'] ?? 0), 'sort' => (int) ($data['sort'] ?? 0), 'online' => (bool) ($data['online'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? false), 'branch_ids' => array_values(array_map('intval', $data['branch_ids'] ?? [])) ?: null,
        ] + $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = GymPlan::create($this->data($request) + ['establishment_id' => $request->user()->establishment_id]);
        $this->gym->syncProduct($plan);
        GymMemberships::ensurePortal($request->user()->establishment); // النادي القائم بلا متجر: تُفتح بوابته مع أول باقة

        return back()->with('status', __('أُضيفت الباقة، وصنفها جاهز للبيع في نقطة البيع وبوابة المشتركين.'));
    }

    public function update(Request $request, GymPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        $plan->update($this->data($request));
        $this->gym->syncProduct($plan);

        return back()->with('status', __('حُفظت الباقة. العضويات القائمة تبقى على رصيدها وقت الشراء.'));
    }

    public function destroy(Request $request, GymPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        if ($plan->memberships()->exists()) {
            $plan->update(['is_active' => false]);
            $plan->product?->update(['is_active' => false]);

            return back()->with('warning', __('عليها اشتراكات، فأُوقفت بدل الحذف.'));
        }
        $plan->product?->delete();
        $plan->delete();

        return back()->with('status', __('حُذفت الباقة.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['static_number' => ['nullable', 'boolean'], 'member_freeze' => ['nullable', 'boolean'], 'online' => ['nullable', 'boolean']]);
        $est = $request->user()->establishment;
        $settings = (array) $est->settings;
        $settings['gym'] = array_map(fn ($k) => (bool) ($data[$k] ?? false), array_combine(array_keys(GymMemberships::DEFAULTS), array_keys(GymMemberships::DEFAULTS)));
        $est->update(['settings' => $settings]);

        return back()->with('status', __('حُفظت الإعدادات.'));
    }
}
