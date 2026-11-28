<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Services\Loyalty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** برنامج ولاء النقاط: الإعدادات وملخص البرنامج، والتعديل اليدوي على رصيد العميل */
class LoyaltyController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $tx = LoyaltyTransaction::where('establishment_id', $est->id);
        $since = now(config('app.display_timezone'))->startOfMonth()->utc();
        $sum = fn (array $types, $from = null) => (int) (clone $tx)->whereIn('type', $types)->when($from, fn ($q) => $q->where('created_at', '>=', $from))->sum('points');
        $soon = now(config('app.display_timezone'))->addDays(30)->toDateString();

        return view('loyalty', [
            'settings' => Loyalty::settings($est),
            'stats' => [
                'members' => Party::where('establishment_id', $est->id)->where('loyalty_points', '>', 0)->count(),
                'outstanding' => (int) Party::where('establishment_id', $est->id)->sum('loyalty_points'),
                'liability' => Loyalty::liability($est->id),
                'earned_month' => $sum(['earn', 'reverse'], $since),
                'redeemed_month' => -$sum(['redeem', 'refund'], $since),
                'expired' => -$sum(['expire']),
                'expiring' => (int) (clone $tx)->where('remaining', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<=', $soon)->sum('remaining'),
            ],
            'top' => Party::where('establishment_id', $est->id)->where('loyalty_points', '>', 0)->orderByDesc('loyalty_points')->limit(10)->get(['id', 'name', 'phone', 'loyalty_points']),
            'recent' => (clone $tx)->with('party:id,name', 'invoice:id,number', 'user:id,name')->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'earn_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'point_value' => ['required', 'numeric', 'gt:0', 'max:100'],
            'min_redeem' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max_redeem_pct' => ['required', 'integer', 'min:1', 'max:100'],
            'expiry_months' => ['required', 'integer', 'min:0', 'max:120'],
            'birthday_points' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'goal_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'goal_period' => ['nullable', Rule::in(array_keys(\App\Services\CustomerGoals::PERIODS))],
            'goal_reward_type' => ['nullable', Rule::in(['points', 'voucher'])],
            'goal_reward' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], [
            'earn_rate' => __('نقاط لكل ريال'), 'point_value' => __('قيمة النقطة'), 'min_redeem' => __('أقل رصيد للاستبدال'),
            'max_redeem_pct' => __('أقصى نسبة من الفاتورة'), 'expiry_months' => __('صلاحية النقاط'),
            'birthday_points' => __('هدية عيد الميلاد'),
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['birthday_points'] = (int) ($data['birthday_points'] ?? 0);
        $data['goal_amount'] = (float) ($data['goal_amount'] ?? 0);
        $data['goal_reward'] = (float) ($data['goal_reward'] ?? 0);
        $data['goal_period'] ??= 'month';
        $data['goal_reward_type'] ??= 'points';
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $data])]);

        return back()->with('status', $data['enabled'] ? __('تم حفظ برنامج الولاء وهو مفعّل في نقطة البيع.') : __('تم حفظ برنامج الولاء (موقوف).'));
    }

    public function adjust(Request $request, Party $party, Loyalty $loyalty): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $request->user()->can('settings'), 404);
        $data = $request->validate([
            'direction' => ['required', 'in:add,deduct'],
            'points' => ['required', 'integer', 'min:1', 'max:10000000'],
            'note' => ['required', 'string', 'max:200'],
        ], [], ['points' => __('النقاط'), 'note' => __('السبب')]);
        DB::transaction(fn () => $loyalty->adjust($party, $data['direction'] === 'add' ? $data['points'] : -$data['points'], $data['note'], $request->user()));

        return back()->with('status', __($data['direction'] === 'add' ? 'تمت إضافة :points نقطة.' : 'تم خصم :points نقطة.', ['points' => number_format($data['points'])]));
    }
}
