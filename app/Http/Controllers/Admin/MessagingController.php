<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\MessageCreditMove;
use App\Models\MessageLog;
use App\Models\PlatformSetting;
use App\Services\MessageCredits;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** رصيد الرسائل في لوحة المنصة (TAS-2883): الأسعار والحد اليومي والباقات، وتقرير التكلفة والإيراد، ومنح الرصيد */
class MessagingController extends Controller
{
    public function edit(Request $request): View
    {
        $tz = config('app.display_timezone');
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now($tz)->format('Y-m');
        $from = Carbon::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfMonth();
        $range = [$from->copy()->setTimezone(config('app.timezone')), $from->copy()->endOfMonth()->setTimezone(config('app.timezone'))];

        $byTier = MessageLog::query()->whereBetween('created_at', $range)->where('status', 'sent')
            ->selectRaw('tier, COUNT(*) AS n, SUM(cost) AS revenue, SUM(platform_cost) AS platform_cost')->groupBy('tier')->reorder()->get()->keyBy('tier');
        $stores = MessageLog::query()->whereBetween('created_at', $range)->whereNotNull('establishment_id')
            ->selectRaw("establishment_id, SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_count, SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) AS blocked_count, SUM(cost) AS revenue, SUM(platform_cost) AS platform_cost")
            ->groupBy('establishment_id')->reorder()->orderByRaw('SUM(platform_cost) DESC')->limit(15)->get();
        $names = Establishment::query()->whereKey($stores->pluck('establishment_id'))->get(['id', 'public_id', 'name'])->keyBy('id');

        return view('admin.messaging', [
            'settings' => MessageCredits::settings(),
            'month' => $month,
            'basic' => $byTier->get('basic'),
            'secondary' => $byTier->get('secondary'),
            'blocked' => MessageLog::query()->whereBetween('created_at', $range)->where('status', 'blocked')->count(),
            'topups' => (float) MessageCreditMove::query()->whereBetween('created_at', $range)->where('type', 'topup')->sum('amount'),
            'granted' => (float) MessageCreditMove::query()->whereBetween('created_at', $range)->where('type', 'grant')->sum('amount'),
            'outstanding' => (float) DB::table('message_balances')->sum('balance'),
            'stores' => $stores, 'names' => $names,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // صف الباقة بلا مبلغ = محذوف
        $request->merge(['packs' => array_values(array_filter((array) $request->input('packs', []), fn ($p) => filled($p['amount'] ?? null)))]);
        $channels = array_keys(MessageCredits::CHANNELS);
        $rules = ['basic_daily' => ['required', 'integer', 'min:0', 'max:100000'], 'low_alert' => ['required', 'numeric', 'min:0', 'max:100000'], 'welcome' => ['required', 'numeric', 'min:0', 'max:100000'],
            'packs' => ['required', 'array', 'min:1', 'max:6'], 'packs.*.amount' => ['required', 'numeric', 'min:1', 'max:100000'], 'packs.*.bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'custom_min' => ['nullable', 'numeric', 'min:1', 'max:100000'], 'custom_max' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            // حدود الرسائل الأساسية للاشتراك بالخدمات (TAS-3498): لخدمة وخدمتين وثلاث، وزيادة الفرع، وحد الرقم في الساعة
            'basic_tiers' => ['nullable', 'array', 'size:3'], 'basic_tiers.*.daily' => ['required_with:basic_tiers', 'integer', 'min:0', 'max:100000'], 'basic_tiers.*.monthly' => ['required_with:basic_tiers', 'integer', 'min:0', 'max:1000000'],
            'basic_branch.daily' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'], 'basic_branch.monthly' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'], 'phone_hourly' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000']];
        foreach ($channels as $c) {
            $rules["price.$c"] = ['required', 'numeric', 'min:0', 'max:100'];
            $rules["cost.$c"] = ['required', 'numeric', 'min:0', 'max:100'];
        }
        $data = $request->validate($rules, [], ['basic_daily' => __('الحد اليومي'), 'low_alert' => __('حد التنبيه'), 'welcome' => __('الرصيد الترحيبي'), 'packs.*.amount' => __('مبلغ الباقة'), 'custom_min' => __('أقل مبلغ يختاره التاجر'), 'custom_max' => __('أعلى مبلغ يختاره التاجر'), 'basic_tiers.*.daily' => __('الحد اليومي'), 'basic_tiers.*.monthly' => __('الحد الشهري'), 'phone_hourly' => __('حد الرقم في الساعة'), 'basic_branch.daily' => __('الحد اليومي'), 'basic_branch.monthly' => __('الحد الشهري')]);
        $cur = MessageCredits::settings();
        $packs = collect($data['packs'])->map(fn ($p) => ['amount' => round((float) $p['amount'], 2), 'bonus' => round((float) ($p['bonus'] ?? 0), 1)])
            ->unique('amount')->sortBy('amount')->values()->all();
        PlatformSetting::put('messaging', [
            'price' => array_map('floatval', $data['price']), 'cost' => array_map('floatval', $data['cost']),
            'basic_daily' => (int) $data['basic_daily'], 'low_alert' => (float) $data['low_alert'], 'welcome' => (float) $data['welcome'], 'packs' => $packs,
            // بلا الحقلين يبقى الحدان كما هما؛ والأعلى لا يقل عن الأدنى (MessageCredits::settings)
            'custom_min' => round((float) ($data['custom_min'] ?? MessageCredits::settings()['custom_min']), 2), 'custom_max' => round((float) ($data['custom_max'] ?? MessageCredits::settings()['custom_max']), 2),
            'basic_tiers' => isset($data['basic_tiers']) ? array_values(array_map(fn ($t) => ['daily' => (int) $t['daily'], 'monthly' => (int) $t['monthly']], $data['basic_tiers'])) : $cur['basic_tiers'],
            'basic_branch' => ['daily' => (int) ($data['basic_branch']['daily'] ?? $cur['basic_branch']['daily']), 'monthly' => (int) ($data['basic_branch']['monthly'] ?? $cur['basic_branch']['monthly'])],
            'phone_hourly' => (int) ($data['phone_hourly'] ?? $cur['phone_hourly']),
        ]);

        return back()->with('status', __('حُفظت أسعار الرسائل.'));
    }

    /** منحة أو تعديل على رصيد متجر من صفحته، بسبب مسجّل يراه التاجر */
    public function credit(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['grant', 'adjust'])],
            'amount' => ['required', 'numeric', 'not_in:0', 'min:-100000', 'max:100000'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], [], ['amount' => __('المبلغ'), 'note' => __('السبب')]);
        abort_if($data['type'] === 'grant' && $data['amount'] < 0, 422);
        MessageCredits::move($store, $data['type'], (float) $data['amount'], trim($data['note']), auth('platform')->user()?->name);

        return redirect()->to(route('admin.stores.show', $store).'#message-credits')->with('status', __('حُدّث رصيد الرسائل: :amount ريال.', ['amount' => number_format(MessageCredits::balance($store), 2)]));
    }
}
