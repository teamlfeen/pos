<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\MarketerPayout;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Platform\Marketing;
use App\Services\OnlineOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * المسوقون بالعمولة في لوحة المنصة (TAS-2975): إضافتهم ورموزهم وإيقافهم، ونسب الخصم والعمولة لكل باقة ومدة،
 * وطلبات السحب (تحويل أو رفض)، وتقرير المبيعات والعمولات المستحقة والمصروفة والعائد.
 */
class MarketerController extends Controller
{
    public const TABS = ['marketers' => 'المسوقون', 'requests' => 'طلبات التسجيل', 'payouts' => 'طلبات السحب', 'settings' => 'النسب والإعدادات'];

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'marketers';

        return view('admin.marketers', [
            'tab' => $tab,
            'rows' => Marketing::report(),
            'totals' => Marketing::totals(),
            'settings' => Marketing::settings(),
            'requests' => $tab === 'requests' ? Marketer::whereIn('status', ['pending', 'rejected'])->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->limit(200)->get() : collect(),
            'pendingCount' => Marketer::where('status', 'pending')->count(),
            'payouts' => $tab === 'payouts' ? MarketerPayout::with('marketer')->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->limit(100)->get() : collect(),
            'plans' => $tab === 'settings' ? Plan::where('is_active', true)->orderBy('sort')->orderBy('id')->get() : collect(),
        ]);
    }

    public function show(Marketer $marketer): View
    {
        return view('admin.marketer', [
            'm' => $marketer,
            'balances' => Marketing::balances($marketer),
            'stores' => Establishment::where('marketer_id', $marketer->id)->with('subscription.plan')->latest('marketer_at')->get(),
            'commissions' => MarketerCommission::where('marketer_id', $marketer->id)->with('establishment:id,name', 'payment:id,cycle,plan_id')->latest('id')->limit(100)->get(),
            'payouts' => MarketerPayout::where('marketer_id', $marketer->id)->latest('id')->get(),
            'usable' => Marketing::usable($marketer),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $m = Marketer::create($this->validated($request));

        return redirect()->route('admin.marketers.show', $m)->with('status', __('أُضيف المسوّق :name برمز :code.', ['name' => $m->name, 'code' => $m->code]));
    }

    public function update(Request $request, Marketer $marketer): RedirectResponse
    {
        $marketer->update($this->validated($request, $marketer));

        return back()->with('status', __('حُفظت بيانات المسوّق.'));
    }

    /** اعتماد طلب تسجيل: يُولَّد الرمز ويُرسل إلى جوال المسوّق (TAS-3127) */
    public function approve(Marketer $marketer): RedirectResponse
    {
        abort_if($marketer->approved(), 404);
        Marketing::approve($marketer);
        rescue(fn () => \App\Services\Outbox::send(null, $marketer->phone, __('اعتُمد تسجيلك في برنامج المسوقين. رمزك :code ورابطك :link', ['code' => $marketer->code, 'link' => Marketing::link($marketer)]), 'marketer_login'), report: false);

        return back()->with('status', __('اعتُمد :name برمز :code.', ['name' => $marketer->name, 'code' => $marketer->code]));
    }

    public function reject(Request $request, Marketer $marketer): RedirectResponse
    {
        abort_if($marketer->approved(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [], ['reason' => __('سبب الرفض')]);
        Marketing::reject($marketer, $data['reason']);

        return back()->with('status', __('رُفض طلب :name.', ['name' => $marketer->name]));
    }

    public function toggle(Marketer $marketer): RedirectResponse
    {
        $marketer->update(['is_active' => ! $marketer->is_active]);

        return back()->with('status', $marketer->is_active ? __('فُعّل المسوّق ورمزه.') : __('أُوقف المسوّق: لا يُقبل رمزه ولا تُحسب له عمولات جديدة.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $types = array_keys(Marketing::TYPES);
        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'auto_approve' => ['nullable', 'boolean'],
            'discount_type' => ['required', Rule::in($types)], 'discount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'commission_type' => ['required', Rule::in($types)], 'commission' => ['required', 'numeric', 'min:0', 'max:100000'],
            'renewals' => ['required', Rule::in(array_keys(Marketing::RENEWALS))],
            'renewal_months' => ['nullable', 'required_if:renewals,period', 'integer', 'min:1', 'max:120'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'cookie_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'min_payout' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'rates' => ['array'],
            'rates.*.*.discount_type' => ['nullable', Rule::in($types)], 'rates.*.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'rates.*.*.commission_type' => ['nullable', Rule::in($types)], 'rates.*.*.commission' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ], [], [
            'discount' => __('خصم المشترك'), 'commission' => __('عمولة المسوّق'), 'hold_days' => __('مدة تعليق العمولة'),
            'cookie_days' => __('مدة حفظ الرابط'), 'min_payout' => __('أقل مبلغ للسحب'), 'renewal_months' => __('مدة عمولة التجديد'),
        ]);
        foreach (['discount' => 'discount_type', 'commission' => 'commission_type'] as $v => $t) {
            if ($data[$t] === 'pct' && $data[$v] > 100) {
                return back()->withErrors([$v => __('النسبة لا تتجاوز 100%.')])->withInput();
            }
        }
        // نسب الباقة والمدة: تُحفظ فقط إن اختلفت عن الافتراضي (الحقل الفارغ = الافتراضي)
        $rates = [];
        foreach ($data['rates'] ?? [] as $planId => $cycles) {
            foreach ((array) $cycles as $cycle => $r) {
                if (! isset(Plan::CYCLE_MONTHS[$cycle]) || ! Plan::whereKey((int) $planId)->exists()) {
                    continue;
                }
                $r = array_filter((array) $r, fn ($v) => $v !== null && $v !== '');
                if (isset($r['discount']) || isset($r['commission'])) {
                    $rates[(int) $planId][$cycle] = [
                        'discount_type' => $r['discount_type'] ?? $data['discount_type'], 'discount' => (float) ($r['discount'] ?? $data['discount']),
                        'commission_type' => $r['commission_type'] ?? $data['commission_type'], 'commission' => (float) ($r['commission'] ?? $data['commission']),
                    ];
                }
            }
        }
        PlatformSetting::put('marketing', [
            'on' => $request->boolean('on'),
            'auto_approve' => $request->boolean('auto_approve'),
            'discount_type' => $data['discount_type'], 'discount' => (float) $data['discount'],
            'commission_type' => $data['commission_type'], 'commission' => (float) $data['commission'],
            'renewals' => $data['renewals'], 'renewal_months' => (int) ($data['renewal_months'] ?? Marketing::DEFAULTS['renewal_months']),
            'hold_days' => (int) $data['hold_days'], 'cookie_days' => (int) $data['cookie_days'], 'min_payout' => (float) $data['min_payout'],
            'rates' => $rates,
        ]);

        return redirect()->route('admin.marketers.index', ['tab' => 'settings'])->with('status', __('حُفظت نسب التسويق بالعمولة.'));
    }

    public function payPayout(Request $request, MarketerPayout $payout): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']], [], ['reference' => __('رقم الحوالة')]);
        Marketing::payPayout($payout, $data['reference'], $request->user('platform')->id);

        return back()->with('status', __('سُجّل تحويل :amount ريال إلى :name.', ['amount' => number_format((float) $payout->amount, 2), 'name' => $payout->marketer->name]));
    }

    public function rejectPayout(Request $request, MarketerPayout $payout): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [], ['reason' => __('سبب الرفض')]);
        Marketing::rejectPayout($payout, $data['reason'], $request->user('platform')->id);

        return back()->with('status', __('رُفض الطلب وعادت عمولاته قابلة للسحب.'));
    }

    private function validated(Request $request, ?Marketer $m = null): array
    {
        $request->merge([
            'phone' => OnlineOrderService::phone((string) $request->input('phone')) ?? $request->input('phone'),
            'code' => Marketing::normalize($request->input('code')),
            'iban' => $request->filled('iban') ? strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban'))) : null,
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20', fn ($a, $v, $fail) => OnlineOrderService::phone((string) $v) === $v || $fail(__('رقم الجوال غير صحيح.')), Rule::unique('marketers', 'phone')->ignore($m?->id)],
            'email' => ['nullable', 'email', 'max:190'],
            'code' => ['nullable', 'string', 'min:3', 'max:20', Rule::unique('marketers', 'code')->ignore($m?->id)],
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'holder' => ['nullable', 'string', 'max:120'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'expires_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:60'],
            'cr_number' => ['nullable', 'digits_between:7,20'],
            'commission_type' => ['nullable', Rule::in(array_keys(Marketing::TYPES))],
            'commission' => ['nullable', 'required_with:commission_type', 'numeric', 'min:0', 'max:100000', fn ($a, $v, $fail) => $request->input('commission_type') === 'pct' && $v > 100 && $fail(__('النسبة لا تتجاوز 100%.'))],
            'discount_type' => ['nullable', Rule::in(array_keys(Marketing::TYPES))],
            'discount' => ['nullable', 'required_with:discount_type', 'numeric', 'min:0', 'max:100000', fn ($a, $v, $fail) => $request->input('discount_type') === 'pct' && $v > 100 && $fail(__('النسبة لا تتجاوز 100%.'))],
        ],['iban.regex' => __('الآيبان سعودي يبدأ بـ SA ويليه 22 رقمًا.')], [
            'name' => __('الاسم'), 'phone' => __('الجوال'), 'code' => __('الرمز'), 'iban' => __('الآيبان'), 'max_uses' => __('حد الاستخدام'), 'expires_on' => __('تاريخ الانتهاء'),
        ]);
        // من يضيفه الأدمن معتمد برمزه، وطلب التسجيل يبقى بلا رمز حتى يُعتمد
        $data['code'] ??= $m ? ($m->approved() ? $m->code : null) : Marketing::newCode($data['name']);
        $data['commission'] = ($data['commission_type'] ?? null) ? $data['commission'] : null;
        $data['discount'] = ($data['discount_type'] ?? null) ? $data['discount'] : null;

        return $data;
    }
}
