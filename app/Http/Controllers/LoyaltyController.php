<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use App\Models\PointCashout;
use App\Models\CustomerGoalReward;
use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\Product;
use App\Models\WalletPass;
use App\Services\CustomerGoals;
use App\Services\Loyalty;
use App\Services\ReferralCashouts;
use App\Services\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** برنامج ولاء النقاط: الإعدادات وملخص البرنامج، والتعديل اليدوي على رصيد العميل */
class LoyaltyController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $tx = LoyaltyTransaction::where('establishment_id', $est->id);
        $since = now(config('app.display_timezone'))->startOfMonth()->tz(config('app.timezone'));
        $sum = fn (array $types, $from = null) => (int) (clone $tx)->whereIn('type', $types)->when($from, fn ($q) => $q->where('created_at', '>=', $from))->sum('points');
        $soon = now(config('app.display_timezone'))->addDays(30)->toDateString();

        return view('loyalty', [
            'settings' => Loyalty::settings($est),
            // الكاش باك (TAS-3373): الإعداد والالتزام القائم (ح/2112)
            'cashback' => \App\Services\Cashback::settings($est),
            'cbStats' => [
                'liability' => round((float) Party::where('establishment_id', $est->id)->sum('cashback_balance'), 2),
                'members' => Party::where('establishment_id', $est->id)->where('cashback_balance', '>', 0)->count(),
                'month' => round((float) \App\Models\CashbackTransaction::where('establishment_id', $est->id)->whereIn('type', ['earn', 'reverse'])->where('created_at', '>=', $since)->sum('amount'), 2),
            ],
            'referral' => Referrals::settings($est),
            'referrers' => Referrals::report($est->id),
            'refTotals' => Referrals::totals($est->id),
            'cashouts' => PointCashout::where('establishment_id', $est->id)->with('party:id,public_id,name,phone', 'giftCard:id,public_id,code', 'decider:id,name')
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->limit(20)->get(),
            'cashoutTotals' => ReferralCashouts::totals($est->id),
            'registers' => CashRegister::with('branch', 'openSession')->forUser($request->user())->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $est->id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
            'goals' => CustomerGoals::all($est),
            'tiers' => collect($est->settings['loyalty']['tiers'] ?? [])->sortBy('min')->values(),
            'boosts' => Loyalty::boosts($est),
            'tierCounts' => ($ts = Loyalty::tiers($est)) ? collect(Loyalty::yearSpend($est->id))->map(fn ($v) => Loyalty::tierOf($ts, $v)['key'] ?? null)->filter()->countBy()->all() : [],
            'categories' => Category::where('establishment_id', $est->id)->orderBy('name')->get(['id', 'public_id', 'name']),
            'products' => Product::where('establishment_id', $est->id)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->get(['id', 'public_id', 'name']),
            'goalStats' => CustomerGoalReward::where('establishment_id', $est->id)->selectRaw('goal_key, count(*) n')->groupBy('goal_key')->pluck('n', 'goal_key'),
            'stats' => [
                'members' => Party::where('establishment_id', $est->id)->where('loyalty_points', '>', 0)->count(),
                'outstanding' => (int) Party::where('establishment_id', $est->id)->sum('loyalty_points'),
                'liability' => Loyalty::liability($est->id),
                'earned_month' => $sum(['earn', 'reverse', 'referral', 'referral_bonus', 'referral_reverse', 'signup'], $since),
                'redeemed_month' => -$sum(['redeem', 'refund'], $since),
                'expired' => -$sum(['expire']),
                'expiring' => (int) (clone $tx)->where('remaining', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<=', $soon)->sum('remaining'),
            ],
            'top' => Party::where('establishment_id', $est->id)->where('loyalty_points', '>', 0)->orderByDesc('loyalty_points')->limit(10)->get(['id', 'public_id', 'name', 'phone', 'loyalty_points']),
            'recent' => (clone $tx)->with('party:id,public_id,name', 'invoice:id,public_id,number', 'onlineOrder:id,public_id,number', 'user:id,public_id,name')->latest('id')->limit(15)->get(),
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
            'signup_points' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            // الحقول القديمة لهدف واحد (للتوافق): تصير الهدف g1
            'goal_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'goal_period' => ['nullable', Rule::in(['month', 'year', 'lifetime'])],
            'goal_reward_type' => ['nullable', Rule::in(['points', 'voucher'])],
            'goal_reward' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], [
            'earn_rate' => __('نقاط لكل ريال'), 'point_value' => __('قيمة النقطة'), 'min_redeem' => __('أقل رصيد للاستبدال'),
            'max_redeem_pct' => __('أقصى نسبة من الفاتورة'), 'expiry_months' => __('صلاحية النقاط'),
            'birthday_points' => __('هدية عيد الميلاد'), 'signup_points' => __('مكافأة التسجيل'),
        ]);
        $data['enabled'] = $request->boolean('enabled');
        $data['birthday_points'] = (int) ($data['birthday_points'] ?? 0);
        $data['signup_points'] = (int) ($data['signup_points'] ?? 0);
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
        // مع التفعيل يحصل كل عميل حالي على بطاقة ولائه (والجدد تلقائيًا عند إضافتهم)
        if (Loyalty::enabled($est)) {
            WalletPass::issueMembers($est->id);
        }

        return back()->with('status', $data['enabled'] ? __('تم حفظ برنامج الولاء وهو مفعّل في نقطة البيع.') : __('تم حفظ برنامج الولاء (موقوف).'));
    }

    /** إعداد الإحالة بالعمولة (TAS-2974) */
    public function referral(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'reward' => ['required', Rule::in(array_keys(Referrals::REWARDS))],
            'points' => ['nullable', 'required_if:reward,fixed', 'integer', 'min:0', 'max:1000000'],
            'pct' => ['nullable', 'required_unless:reward,fixed', 'numeric', 'min:0', 'max:100'],
            'days' => ['nullable', 'required_if:reward,period_pct', 'integer', 'min:1', 'max:3650'],
            'new_bonus' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'monthly_cap' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'cashout' => ['nullable', 'boolean'],
            'cashout_to' => ['nullable', Rule::in(array_keys(Referrals::CASHOUT_TO))],
            'cashout_value' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cashout_min' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ], [], [
            'cashout_to' => __('التحويل إلى'), 'cashout_value' => __('قيمة النقطة عند التحويل'), 'cashout_min' => __('أقل عدد نقاط للتحويل'),
            'reward' => __('نوع المكافأة'), 'points' => __('نقاط عن كل عميل جديد'), 'pct' => __('النسبة %'), 'days' => __('المدة بالأيام'),
            'new_bonus' => __('نقاط ترحيب للعميل الجديد'), 'monthly_cap' => __('الحد الشهري للمحيل'), 'min_order' => __('أقل قيمة للطلب'),
        ]);
        $data['on'] = $request->boolean('on');
        $data['cashout'] = $request->boolean('cashout');
        $data['cashout_to'] ??= 'both';
        $data['cashout_min'] ??= Referrals::DEFAULTS['cashout_min'];
        $est = $request->user()->establishment;
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['referral'] = array_merge(Referrals::DEFAULTS, $loyalty['referral'] ?? [], array_map(fn ($v) => $v ?? 0, $data));
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);

        return back()->with('status', $data['on'] ? __('تم حفظ برنامج الإحالة وهو مفعّل في المتجر الإلكتروني.') : __('تم حفظ برنامج الإحالة (موقوف).'));
    }

    /** دفع طلب سحب نقاط الإحالة من صندوق (TAS-2974) */
    public function payCashout(Request $request, PointCashout $cashout, ReferralCashouts $service): RedirectResponse
    {
        $u = $request->user();
        abort_unless($cashout->establishment_id === $u->establishment_id && $u->can('settings') && $u->can('manage-cash'), 403);
        $registers = CashRegister::forUser($u)->where('is_active', true)->pluck('id')->all();
        $data = $request->validate([
            'cash_register_id' => ['required', Rule::in($registers)],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
        ], ['reference.required_if' => __('اكتب رقم التحويل.')]);
        $service->pay($cashout, CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']), $data, $u);

        return redirect(route('loyalty.index').'#cashouts')->with('status', __('صُرف :amount لـ:name مقابل :n نقطة.', ['amount' => number_format((float) $cashout->amount, 2), 'name' => $cashout->party->name, 'n' => number_format($cashout->points)]));
    }

    public function rejectCashout(Request $request, PointCashout $cashout, ReferralCashouts $service): RedirectResponse
    {
        $u = $request->user();
        abort_unless($cashout->establishment_id === $u->establishment_id && $u->can('settings'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [], ['reason' => __('سبب الرفض')]);
        $service->reject($cashout, $data['reason'], $u);

        return redirect(route('loyalty.index').'#cashouts')->with('status', __('رُفض الطلب وبقيت النقاط في رصيد العميل.'));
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
            'metric' => ['nullable', Rule::in(array_keys(CustomerGoals::METRICS))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'period' => ['required', Rule::in(array_keys(CustomerGoals::PERIODS))],
            'min' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'per_day' => ['nullable', 'boolean'],
            'min_basis' => ['nullable', Rule::in(['invoice', 'day'])],
            'scope' => ['nullable', Rule::in(['all', 'categories', 'products'])],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
            'from' => ['nullable', 'required_if:period,range', 'date'],
            'to' => ['nullable', 'required_if:period,range', 'date', 'after_or_equal:from'],
            'type' => ['required', Rule::in(CustomerGoals::TYPES)],
            'reward' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            // صنف مجاني (TAS-3407): الصنف، وreward = كميته
            'reward_product_id' => ['nullable', 'required_if:type,item', 'integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
            'active' => ['boolean'],
        ], ['from.required_if' => __('حدد بداية الفترة.'), 'to.required_if' => __('حدد نهاية الفترة.')], [
            'amount' => __('مبلغ الهدف'), 'reward' => __('قيمة المكافأة'), 'to' => __('نهاية الفترة'), 'from' => __('بداية الفترة'),
        ]);
        $metric = $data['metric'] ?? 'spend';
        $scope = $metric === 'items' ? ($data['scope'] ?? 'all') : 'all';
        $ids = match ($scope) {
            'categories' => $data['category_ids'] ?? [], 'products' => $data['product_ids'] ?? [], default => []
        };
        if ($metric === 'visits' && $data['period'] === 'invoice') {
            throw ValidationException::withMessages(['period' => __('بطاقة الزيارات تُحسب عبر أكثر من فاتورة — اختر فترة أخرى.')]);
        }
        if ($metric !== 'spend' && floor((float) $data['amount']) != (float) $data['amount']) {
            throw ValidationException::withMessages(['amount' => __('عدد الأختام رقم صحيح.')]);
        }
        if ($scope !== 'all' && ! $ids) {
            throw ValidationException::withMessages([$scope === 'products' ? 'product_ids' : 'category_ids' => $scope === 'products' ? __('اختر صنفًا واحدًا على الأقل.') : __('اختر تصنيفًا واحدًا على الأقل.')]);
        }
        $goal = ['key' => $key ?? 'g'.(collect($goals)->map(fn ($g) => (int) substr($g['key'], 1))->max() + 1), 'name' => trim((string) ($data['name'] ?? '')) ?: null,
            'metric' => $metric, 'min' => $metric === 'visits' ? (float) ($data['min'] ?? 0) : 0,
            'per_day' => $metric === 'visits' ? $request->boolean('per_day', true) : true, 'min_basis' => $metric === 'visits' && ($data['min_basis'] ?? null) === 'day' ? 'day' : 'invoice', 'scope' => $scope, 'ids' => array_values(array_map('intval', $ids)),
            'amount' => (float) $data['amount'], 'period' => $data['period'],
            'from' => $data['period'] === 'range' ? substr($data['from'], 0, 10) : null, 'to' => $data['period'] === 'range' ? substr($data['to'], 0, 10) : null,
            'type' => $data['type'], 'reward' => $data['type'] === 'points' ? (float) (int) $data['reward'] : (float) $data['reward'], 'active' => $request->boolean('active', true)]
            + ($data['type'] === 'item' ? ['product_id' => (int) $data['reward_product_id']] : []);
        if ($data['type'] === 'item' && ($goal['reward'] > 100 || floor($goal['reward']) != $goal['reward'])) {
            throw ValidationException::withMessages(['reward' => __('كمية الصنف المجاني عدد صحيح من 1 إلى 100.')]);
        }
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

    /** إضافة مستوى عملاء أو تعديله ($key) */
    public function saveTier(Request $request, ?string $key = null): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $tiers = $est->settings['loyalty']['tiers'] ?? [];
        abort_if($key !== null && ! collect($tiers)->contains('key', $key), 404);
        abort_if($key === null && count($tiers) >= Loyalty::MAX_TIERS, 422, __('الحد الأقصى :n مستويات.', ['n' => Loyalty::MAX_TIERS]));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'min' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'multiplier' => ['nullable', 'numeric', 'min:1', 'max:10'],
        ], [], ['name' => __('اسم المستوى'), 'min' => __('مشتريات آخر 12 شهرًا'), 'discount' => __('نسبة الخصم'), 'multiplier' => __('مضاعف النقاط')]);
        if (collect($tiers)->contains(fn ($t) => $t['key'] !== $key && abs((float) $t['min'] - (float) $data['min']) < 0.01)) {
            throw ValidationException::withMessages(['min' => __('يوجد مستوى آخر بالحد نفسه.')]);
        }
        if (! ((float) ($data['discount'] ?? 0) > 0) && ! ((float) ($data['multiplier'] ?? 1) > 1)) {
            throw ValidationException::withMessages(['discount' => __('حدد ميزة للمستوى: نسبة خصم أو مضاعف نقاط أكبر من 1.')]);
        }
        $tier = ['key' => $key ?? 't'.((int) collect($tiers)->map(fn ($t) => (int) substr($t['key'], 1))->max() + 1), 'name' => trim($data['name']),
            'min' => (float) $data['min'], 'discount' => (float) ($data['discount'] ?? 0), 'multiplier' => (float) ($data['multiplier'] ?? 1)];
        $tiers = $key === null ? [...$tiers, $tier] : array_map(fn ($t) => $t['key'] === $key ? $tier : $t, $tiers);
        $this->storeTiers($est, $tiers);

        return redirect()->to(route('loyalty.index').'#tiers')->with('status', $key ? __('تم تعديل المستوى.') : __('أُضيف المستوى.'));
    }

    public function destroyTier(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $this->storeTiers($est, array_filter($est->settings['loyalty']['tiers'] ?? [], fn ($t) => $t['key'] !== $key));

        return redirect()->to(route('loyalty.index').'#tiers')->with('status', __('حُذف المستوى.'));
    }

    /** نقاط لكل ريال لتصنيفات وأصناف بعينها (TAS-3374)، تغلب النسبة العامة */
    public function rates(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'categories' => ['nullable', 'array', 'max:200'],
            'categories.*.id' => ['nullable', 'integer', Rule::exists(Category::class, 'id')->where('establishment_id', $est->id)],
            'categories.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'products' => ['nullable', 'array', 'max:500'],
            'products.*.id' => ['nullable', 'integer', Rule::exists(Product::class, 'id')->where('establishment_id', $est->id)],
            'products.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['categories.*.rate' => __('نقاط لكل ريال'), 'products.*.rate' => __('نقاط لكل ريال')]);
        // الصف بلا صنف/تصنيف أو بلا قيمة يُهمل، والمكرر يأخذ آخر قيمة
        $rules = fn (string $k) => collect($data[$k] ?? [])->filter(fn ($r) => ! empty($r['id']) && isset($r['rate']) && $r['rate'] !== '')
            ->mapWithKeys(fn ($r) => [(int) $r['id'] => (float) $r['rate']])->all();
        $loyalty = ['categories' => $rules('categories'), 'products' => $rules('products')] + ($est->settings['loyalty'] ?? []);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);

        return redirect()->to(route('loyalty.index').'#rates')->with('status', __('تم حفظ نقاط الأصناف والتصنيفات.'));
    }

    /** إضافة فترة مضاعفة نقاط أو تعديلها ($key) */
    public function saveBoost(Request $request, ?string $key = null): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $boosts = $est->settings['loyalty']['boosts'] ?? [];
        abort_if($key !== null && ! collect($boosts)->contains('key', $key), 404);
        abort_if($key === null && count($boosts) >= Loyalty::MAX_BOOSTS, 422, __('الحد الأقصى :n فترات.', ['n' => Loyalty::MAX_BOOSTS]));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'multiplier' => ['required', 'numeric', 'gt:1', 'max:10'],
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['integer', 'between:0,6'],
        ], [], ['name' => __('اسم الفترة'), 'from' => __('من'), 'to' => __('إلى'), 'multiplier' => __('مضاعف النقاط'), 'days' => __('الأيام')]);
        $days = collect($data['days'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();
        $boost = ['key' => $key ?? 'b'.((int) collect($boosts)->map(fn ($b) => (int) substr($b['key'], 1))->max() + 1), 'name' => trim($data['name']),
            'from' => $data['from'], 'to' => $data['to'], 'multiplier' => (float) $data['multiplier'], 'days' => count($days) === 7 ? [] : $days];
        $boosts = $key === null ? [...$boosts, $boost] : array_map(fn ($b) => $b['key'] === $key ? $boost : $b, $boosts);
        $this->storeBoosts($est, $boosts);

        return redirect()->to(route('loyalty.index').'#boosts')->with('status', $key ? __('تم تعديل الفترة.') : __('أُضيفت فترة المضاعفة.'));
    }

    public function destroyBoost(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $this->storeBoosts($est, array_filter($est->settings['loyalty']['boosts'] ?? [], fn ($b) => $b['key'] !== $key));

        return redirect()->to(route('loyalty.index').'#boosts')->with('status', __('حُذفت الفترة.'));
    }

    private function storeBoosts($est, array $boosts): void
    {
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['boosts'] = collect($boosts)->sortBy('from')->values()->all();
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    private function storeTiers($est, array $tiers): void
    {
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['tiers'] = collect($tiers)->sortBy('min')->values()->all();
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    private function storeGoals($est, array $goals): void
    {
        $loyalty = $est->settings['loyalty'] ?? [];
        unset($loyalty['goal_amount'], $loyalty['goal_period'], $loyalty['goal_reward_type'], $loyalty['goal_reward']);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => ['goals' => array_values($goals)] + $loyalty])]);
        // بطاقات العملاء في المحفظة تعرض الأختام وعددها (TAS-3805)، فتتحدث مع كل تعديل في بطاقة الأختام
        \App\Jobs\RefreshLoyaltyCards::dispatch($est->id)->afterCommit();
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
