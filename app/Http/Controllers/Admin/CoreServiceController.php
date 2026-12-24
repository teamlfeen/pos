<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\CoreService;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Platform\ServicePricing;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الخدمات الأساسية وأسعارها وما تشمله، وخصم الجمع والفروع، وسعر الزيادة، وجدول اقتراح الخدمات في التسجيل (TAS-3498) */
class CoreServiceController extends Controller
{
    public function index(): View
    {
        $subs = Subscription::query()->whereNotNull('services')->pluck('services');

        return view('admin.core-services', [
            'services' => ServicePricing::catalog(),
            'settings' => ServicePricing::settings(),
            'modes' => Activity::MODES,
            // عدد المشتركين في كل خدمة
            'counts' => $subs->flatten()->countBy()->all(),
            'example' => ServicePricing::quote(['pos', 'menu'], 'yearly', ['branches' => 2, 'registers' => 5, 'users' => 12]),
            'paidAddons' => ServicePricing::paidAddons(),
        ]);
    }

    public function update(Request $request, CoreService $service): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'name_en' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'description_en' => ['nullable', 'string', 'max:300'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'price_yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'branch_monthly' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'branch_yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'branch_discount' => ['nullable', 'boolean'],
            'registers_included' => ['required', 'integer', 'min:0', 'max:1000'],
            'users_included' => ['required', 'integer', 'min:0', 'max:1000'],
            'products_included' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'addons' => ['nullable', 'array'],
            'addons.*' => [Rule::in(array_keys(Addons::ALL))],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [], ['name' => __('الاسم'), 'price_monthly' => __('السعر الشهري'), 'price_yearly' => __('السعر السنوي'), 'branch_monthly' => __('سعر الفرع الإضافي'), 'branch_yearly' => __('سعر الفرع الإضافي'),
            'registers_included' => __('الصناديق المشمولة'), 'users_included' => __('المستخدمون المشمولون'), 'products_included' => __('المنتجات المشمولة')]);
        // الفرع الإضافي: الحقلان معًا أو لا شيء (الخدمة لا تُسعّر بالفروع)
        $perBranch = filled($data['branch_monthly'] ?? null) || filled($data['branch_yearly'] ?? null);
        $service->update([
            ...$data,
            'branch_monthly' => $perBranch ? (float) ($data['branch_monthly'] ?? 0) : null,
            'branch_yearly' => $perBranch ? (float) ($data['branch_yearly'] ?? 0) : null,
            'branch_discount' => $perBranch && $request->boolean('branch_discount'),
            'addons' => array_values($data['addons'] ?? []),
            'is_active' => $request->boolean('is_active'),
            'sort' => $data['sort'] ?? $service->sort,
        ]);

        return back()->with('status', __('حُفظت خدمة «:name». السعر الجديد يُطبّق على كل دفعة أو تجديد بعد الآن.', ['name' => $service->name]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $keys = ServicePricing::catalog()->pluck('key')->all();
        $data = $request->validate([
            'bundle' => ['required', 'array'],
            'bundle.2' => ['required', 'numeric', 'min:0', 'max:90'],
            'bundle.3' => ['required', 'numeric', 'min:0', 'max:90'],
            'branch_tiers' => ['nullable', 'array', 'max:5'],
            'branch_tiers.*.from' => ['nullable', 'integer', 'min:2', 'max:10000'],
            'branch_tiers.*.pct' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'register.monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'register.yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'users.pack' => ['required', 'integer', 'min:1', 'max:1000'],
            'users.monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'users.yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'unified.monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'unified.yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'unified.renewal' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'unified.branch_monthly' => ['required', 'numeric', 'min:0', 'max:100000'],
            'unified.branch_yearly' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'unified.channel_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'unified.registers' => ['required', 'integer', 'min:0', 'max:1000'],
            'unified.users' => ['required', 'integer', 'min:0', 'max:1000'],
            'suggest' => ['required', 'array'],
            'suggest.*' => ['array'],
            'suggest.*.*' => ['array', 'min:1'],
            'suggest.*.*.*' => [Rule::in($keys)],
        ], ['suggest.*.*.min' => __('اختر خدمة واحدة على الأقل لكل حالة في جدول الاقتراح.')], [
            'bundle.2' => __('خصم خدمتين'), 'bundle.3' => __('خصم ثلاث خدمات'), 'branch_tiers.*.from' => __('من الفرع'), 'branch_tiers.*.pct' => __('نسبة الخصم'),
            'register.monthly' => __('سعر الصندوق الإضافي'), 'register.yearly' => __('سعر الصندوق الإضافي'), 'users.pack' => __('حزمة المستخدمين'),
            'users.monthly' => __('سعر حزمة المستخدمين'), 'users.yearly' => __('سعر حزمة المستخدمين'),
            'unified.monthly' => __('السعر الشهري'), 'unified.yearly' => __('سعر السنة الأولى'), 'unified.renewal' => __('سعر التجديد السنوي'),
            'unified.branch_monthly' => __('سعر الفرع الإضافي'), 'unified.branch_yearly' => __('سعر الفرع الإضافي'),
            'unified.channel_pct' => __('خصم القناة الإضافية'), 'unified.registers' => __('الصناديق المشمولة'), 'unified.users' => __('المستخدمون المشمولون'),
        ]);
        $suggest = [];
        foreach (array_keys(Activity::MODES) as $mode) {
            foreach (array_keys(ServicePricing::SELLS) as $sells) {
                $suggest[$mode][$sells] = array_values(array_intersect($keys, (array) ($data['suggest'][$mode][$sells] ?? []))) ?: ServicePricing::DEFAULTS['suggest'][$mode][$sells] ?? ['pos'];
            }
        }
        $wasOn = ServicePricing::unified() !== null;
        $oldBranch = ['monthly' => ServicePricing::settings()['unified']['branch_monthly'], 'yearly' => ServicePricing::settings()['unified']['branch_yearly']];
        $oldChannelPct = ServicePricing::settings()['unified']['channel_pct'];
        PlatformSetting::put('service_pricing', [
            'bundle' => ['2' => (float) $data['bundle'][2], '3' => (float) $data['bundle'][3]],
            'branch_tiers' => collect($data['branch_tiers'] ?? [])->filter(fn ($t) => filled($t['from'] ?? null) && filled($t['pct'] ?? null))
                ->map(fn ($t) => ['from' => (int) $t['from'], 'pct' => (float) $t['pct']])->unique('from')->sortBy('from')->values()->all(),
            'register' => ['monthly' => (float) $data['register']['monthly'], 'yearly' => (float) $data['register']['yearly']],
            'users' => ['pack' => (int) $data['users']['pack'], 'monthly' => (float) $data['users']['monthly'], 'yearly' => (float) $data['users']['yearly']],
            'suggest' => $suggest,
            // السعر الأساسي الموحد (TAS-3635)
            'unified' => ['on' => $request->boolean('unified.on')] + array_map('floatval', array_diff_key($data['unified'], ['registers' => 1, 'users' => 1]))
                + ['registers' => (int) $data['unified']['registers'], 'users' => (int) $data['unified']['users']],
        ]);

        // تفعيل السعر الموحد بعد إيقافه: من يرتفع سعره يبقى على سعره حتى نهاية فترته ويُشعر
        $n = ! $wasOn ? ServicePricing::announceUnified() : 0;
        // رفع سعر الفرع الإضافي (TAS-3866): من يرتفع سعره بفروعه الحالية يبقى على السعر القديم حتى موعد التغيير ويُشعر
        $u = ServicePricing::settings()['unified'];
        $wasOn && ($u['branch_monthly'] > $oldBranch['monthly'] || $u['branch_yearly'] > $oldBranch['yearly']) && $n += ServicePricing::announceBranchPrice($oldBranch);
        // تقليل خصم القناة الإضافية (TAS-3926): من له أكثر من قناة يبقى على سعره حتى التجديد ويُشعر
        $wasOn && $u['channel_pct'] < $oldChannelPct && $n += ServicePricing::announceChannels();

        return back()->with('status', __('حُفظت الأسعار والخصومات وجدول الاقتراح.').($n ? ' '.__('أُشعر :n مشتركًا بتغيّر سعرهم.', ['n' => $n]) : ''));
    }
}
