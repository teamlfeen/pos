<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\CustomerGoalReward;
use App\Services\CustomerGoals;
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
            'goals' => CustomerGoals::all($est),
            'goalStats' => CustomerGoalReward::where('establishment_id', $est->id)->selectRaw('goal_key, count(*) n')->groupBy('goal_key')->pluck('n', 'goal_key'),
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
            // الحقول القديمة لهدف واحد (للتوافق): تصير الهدف g1
            'goal_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'goal_period' => ['nullable', Rule::in(['month', 'year', 'lifetime'])],
            'goal_reward_type' => ['nullable', Rule::in(['points', 'voucher'])],
            'goal_reward' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], [
            'earn_rate' => __('نقاط لكل ريال'), 'point_value' => __('قيمة النقطة'), 'min_redeem' => __('أقل رصيد للاستبدال'),
            'max_redeem_pct' => __('أقصى نسبة من الفاتورة'), 'expiry_months' => __('صلاحية النقاط'),
            'birthday_points' => __('هدية عيد الميلاد'),
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['birthday_points'] = (int) ($data['birthday_points'] ?? 0);
        $est = $request->user()->establishment;
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['goals'] = CustomerGoals::all($est); // القواعد لا تمس الأهداف
        if ($request->has('goal_amount')) {
            $loyalty['goals'] = array_values(array_filter($loyalty['goals'], fn ($g) => $g['key'] !== 'g1'));
            if ((float) $data['goal_amount'] > 0) {
                array_unshift($loyalty['goals'], ['key' => 'g1', 'name' => null, 'amount' => (float) $data['goal_amount'], 'period' => $data['goal_period'] ?? 'month',
                    'type' => $data['goal_reward_type'] ?? 'points', 'reward' => (float) ($data['goal_reward'] ?? 0), 'active' => true]);
            }
        }
        unset($data['goal_amount'], $data['goal_period'], $data['goal_reward_type'], $data['goal_reward'], $loyalty['goal_amount'], $loyalty['goal_period'], $loyalty['goal_reward_type'], $loyalty['goal_reward']);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => array_merge($loyalty, $data)])]);

        return back()->with('status', $data['enabled'] ? __('تم حفظ برنامج الولاء وهو مفعّل في نقطة البيع.') : __('تم حفظ برنامج الولاء (موقوف).'));
    }

    /** إضافة هدف شراء أو تعديله ($key) */
    public function saveGoal(Request $request, ?string $key = null): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $goals = CustomerGoals::all($est);
        abort_if($key !== null && ! collect($goals)->contains('key', $key), 404);
        abort_if($key === null && count($goals) >= CustomerGoals::MAX_GOALS, 422, __('الحد الأقصى :n أهداف.', ['n' => CustomerGoals::MAX_GOALS]));
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'period' => ['required', Rule::in(array_keys(CustomerGoals::PERIODS))],
            'from' => ['nullable', 'required_if:period,range', 'date'],
            'to' => ['nullable', 'required_if:period,range', 'date', 'after_or_equal:from'],
            'type' => ['required', Rule::in(['points', 'voucher'])],
            'reward' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'active' => ['boolean'],
        ], ['from.required_if' => __('حدد بداية الفترة.'), 'to.required_if' => __('حدد نهاية الفترة.')], [
            'amount' => __('مبلغ الهدف'), 'reward' => __('قيمة المكافأة'), 'to' => __('نهاية الفترة'), 'from' => __('بداية الفترة'),
        ]);
        $goal = ['key' => $key ?? 'g'.(collect($goals)->map(fn ($g) => (int) substr($g['key'], 1))->max() + 1), 'name' => trim((string) ($data['name'] ?? '')) ?: null,
            'amount' => (float) $data['amount'], 'period' => $data['period'],
            'from' => $data['period'] === 'range' ? substr($data['from'], 0, 10) : null, 'to' => $data['period'] === 'range' ? substr($data['to'], 0, 10) : null,
            'type' => $data['type'], 'reward' => $data['type'] === 'points' ? (float) (int) $data['reward'] : (float) $data['reward'], 'active' => $request->boolean('active', true)];
        $goals = $key === null ? [...$goals, $goal] : array_map(fn ($g) => $g['key'] === $key ? $goal : $g, $goals);
        $this->storeGoals($est, $goals);

        return redirect()->to(route('loyalty.index').'#goals')->with('status', $key ? __('تم تعديل الهدف.') : __('أُضيف الهدف.'));
    }

    public function destroyGoal(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $this->storeGoals($est, array_values(array_filter(CustomerGoals::all($est), fn ($g) => $g['key'] !== $key)));

        return redirect()->to(route('loyalty.index').'#goals')->with('status', __('حُذف الهدف، وتبقى مكافآته السابقة في السجل.'));
    }

    private function storeGoals($est, array $goals): void
    {
        $loyalty = $est->settings['loyalty'] ?? [];
        unset($loyalty['goal_amount'], $loyalty['goal_period'], $loyalty['goal_reward_type'], $loyalty['goal_reward']);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => ['goals' => array_values($goals)] + $loyalty])]);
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
