<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AddonEvent;
use App\Models\AddonPolicyChange;
use App\Models\AddonPrice;
use App\Platform\AddonLedger;
use App\Support\AddonFit;
use App\Support\AddonPolicy;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** أسعار الإضافات ونموذج تسعيرها (مجانية، أو لمرة واحدة، أو شهرية/سنوية)، وتقرير إيرادها */
class AddonPriceController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['revenue', 'log'], true) ? $request->query('tab') : 'prices';
        // فترة تقرير الإيراد: هذا الشهر، أو آخر 30 يومًا، أو هذه السنة، أو كل المدة
        $period = in_array($request->query('period'), ['month', '30', 'year', 'all'], true) ? $request->query('period') : 'year';
        $tz = config('app.display_timezone');
        $from = match ($period) {
            'month' => now($tz)->startOfMonth()->setTimezone(config('app.timezone')),
            '30' => now()->subDays(30),
            'year' => now($tz)->startOfYear()->setTimezone(config('app.timezone')),
            'all' => null,
        };

        return view('admin.addons', [
            'tab' => $tab, 'period' => $period,
            'addons' => Addons::catalog(), 'prices' => AddonPrice::query()->get()->keyBy('addon_key'),
            'revenue' => $tab === 'revenue' ? AddonLedger::revenue($from, now()->addMinute()) : null,
            'log' => $tab === 'log' ? AddonPolicyChange::query()->with('admin')->latest('created_at')->latest('id')->paginate(30)->withQueryString() : null,
            'events' => $tab === 'revenue' ? AddonEvent::query()->whereIn('event', ['trial', 'purchased', 'subscribed', 'renewed', 'renew_stopped'])->with('establishment')->latest()->latest('id')->limit(15)->get() : collect(),
        ]);
    }

    /**
     * نموذج التسعير لكل إضافة (TAS-2882): free، أو once بسعر، أو recurring بسعر شهري و/أو سنوي، مع أيام تجربة للمدفوعة.
     * الطلب القديم بلا model يُفهم من الأسعار (شهري/سنوي = اشتراك).
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*.model' => ['nullable', Rule::in(array_keys(AddonPrice::MODELS))],
            'prices.*.once' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'prices.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'prices.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'prices.*.trial' => ['nullable', 'integer', 'min:0', 'max:365'],
        ], [], ['prices.*.once' => __('سعر الشراء'), 'prices.*.monthly' => __('السعر الشهري'), 'prices.*.yearly' => __('السعر السنوي'), 'prices.*.trial' => __('أيام التجربة')]);
        $errors = [];
        $rows = [];
        foreach ($data['prices'] ?? [] as $key => $p) {
            if (! isset(Addons::catalog()[$key])) {
                continue;
            }
            [$once, $monthly, $yearly] = [(float) ($p['once'] ?? 0), (float) ($p['monthly'] ?? 0), (float) ($p['yearly'] ?? 0)];
            $model = $p['model'] ?? ($monthly > 0 || $yearly > 0 ? 'recurring' : 'free');
            $name = __(Addons::name($key));
            if ($model === 'once' && $once <= 0) {
                $errors["prices.$key.once"] = __('«:name»: أدخل سعر الشراء لمرة واحدة.', ['name' => $name]);
            } elseif ($model === 'recurring' && $monthly <= 0 && $yearly <= 0) {
                $errors["prices.$key.monthly"] = __('«:name»: أدخل السعر الشهري أو السنوي.', ['name' => $name]);
            }
            $rows[$key] = [
                'model' => $model,
                'price_once' => $model === 'once' ? $once : 0,
                'price_monthly' => $model === 'recurring' ? $monthly : 0,
                'price_yearly' => $model === 'recurring' ? $yearly : 0,
                'trial_days' => $model === 'free' ? 0 : (int) ($p['trial'] ?? 0),
            ];
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }
        foreach ($rows as $key => $row) {
            AddonPrice::query()->updateOrCreate(['addon_key' => $key], $row);
        }

        \Illuminate\Support\Once::flush(); // Addons::prices محفوظة لهذا الطلب

        return back()->with('status', __('حُفظت أسعار الإضافات.'));
    }

    /**
     * سياسة الإضافة (TAS-3074): متاحة للجميع، أو للمنشآت الحالية فقط (المسجّلة قبل تاريخ، والافتراضي الآن)، أو موقوفة
     * مع إبقاء المشتركين حتى نهاية اشتراكهم أو لا، والتجربة المجانية، والشارة، وملاحظة للتجار. كل تغيير يُسجَّل.
     */
    public function policy(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(Addons::catalog()[$key]), 404);
        $data = $request->validate([
            'availability' => ['required', Rule::in(array_keys(AddonPolicy::STATES))],
            'available_before' => ['nullable', 'date', 'required_if:availability,existing'],
            'keep_subscribers' => ['boolean'],
            'allow_trial' => ['boolean'],
            'badge' => ['nullable', Rule::in(array_keys(AddonPolicy::BADGES))],
            'notice' => ['nullable', 'string', 'max:300'],
            'notice_en' => ['nullable', 'string', 'max:300'],
        ], [], ['available_before' => __('تاريخ التسجيل'), 'notice' => __('ملاحظة للتجار'), 'notice_en' => __('ملاحظة للتجار (إنجليزي)')]);
        if ($data['availability'] === 'existing' && filled($data['available_before'] ?? null)) {
            // التاريخ يُدخل بتوقيت العرض ويُحفظ بتوقيت التطبيق
            $data['available_before'] = Carbon::parse($data['available_before'], config('app.display_timezone'))->timezone(config('app.timezone'));
        }
        $changes = AddonPolicy::save($key, $data, auth('platform')->id());
        $name = __(Addons::name($key));

        return back()->with('status', $changes ? __('حُفظت إعدادات «:name»: :state.', ['name' => $name, 'state' => __(AddonPolicy::STATES[$data['availability']])]) : __('لا تغيير في إعدادات «:name».', ['name' => $name]));
    }

    /** الأنشطة المناسبة لإضافة (TAS-2951): كل الأنشطة، أو قطاعات وأنشطة من دليل الأنشطة، أو restore للعودة إلى الافتراضي */
    public function fit(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(Addons::ALL[$key]), 404);
        $data = $request->validate(['all' => ['boolean'], 'restore' => ['boolean'], 'sectors' => ['array'], 'sectors.*' => ['string', 'max:40'], 'kinds' => ['array'], 'kinds.*' => ['string', 'max:40']]);
        AddonFit::save($key, (bool) ($data['all'] ?? false), $data['sectors'] ?? [], $data['kinds'] ?? [], (bool) ($data['restore'] ?? false));

        return back()->with('status', __('حُفظت الأنشطة المناسبة لـ«:name»: :list.', ['name' => __(Addons::ALL[$key][0]), 'list' => AddonFit::describe($key)]));
    }
}
