<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * الإحالة بالعمولة (TAS-2974): العميل يسوّق للمتجر برمزه أو رابطه أو بطاقته، فيكسب نقاط ولاء عن كل عميل جديد يجلبه.
 * - الرمز: parties.referral_code (6 أحرف لكل منشأة)، ورقم العميل المطبوع على بطاقته (parties.code) يعمل عمله.
 * - الرابط ‎?r=CODE يحفظ الرمز في كوكي المتجر 30 يومًا، والرمز المكتوب أو الممسوح في صفحة الدفع يغلب الكوكي.
 * - الإسناد عند الطلب: للعميل الجديد فقط (بلا طلب مكتمل ولا فاتورة سابقة) أو لمن أحاله المحيل نفسه سابقًا، ولا يحيل العميل نفسه.
 * - المكافأة عند اكتمال الطلب (فاتورته)، لا عند إنشائه، والإلغاء قبل الاكتمال لا يمنح شيئًا، والمرتجع يسحب حصته.
 * القيد: مصروف الولاء ↔ التزام النقاط (حركة بلا فاتورة، مرتبطة بالطلب).
 */
class Referrals
{
    public const COOKIE_DAYS = 30;

    public const REWARDS = [
        'fixed' => 'نقاط ثابتة عن كل عميل جديد',
        'first_pct' => 'نسبة من أول طلب',
        'period_pct' => 'نسبة من طلباته خلال مدة',
    ];

    public const DEFAULTS = [
        'on' => false,
        'reward' => 'fixed',
        'points' => 100,     // fixed: نقاط عن كل عميل جديد
        'pct' => 5,          // first_pct/period_pct: نسبة من قيمة المنتجات تُمنح نقاطًا بقيمتها
        'days' => 90,        // period_pct: مدة احتساب طلبات العميل الجديد
        'new_bonus' => 0,    // نقاط ترحيب للعميل الجديد مع أول طلب مكتمل
        'monthly_cap' => 0,  // أقصى نقاط إحالة للمحيل في الشهر (0 = بلا حد)
        'min_order' => 0,    // أقل قيمة منتجات للطلب ليُحتسب
        'cashout' => false,  // تحويل نقاط الإحالة إلى مال (ReferralCashouts)
        'cashout_to' => 'both', // credit = رصيد شراء فوري، cash = سحب يعتمده التاجر، both = الاثنان
        'cashout_value' => 0,   // ريال لكل نقطة عند التحويل (0 = قيمة النقطة في البرنامج)
        'cashout_min' => 500,   // أقل عدد نقاط للتحويل
    ];

    public const CASHOUT_TO = ['both' => 'رصيد شراء أو سحب نقدي', 'credit' => 'رصيد شراء فقط', 'cash' => 'سحب نقدي فقط'];

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // بلا 0/O و1/I

    public static function settings(Establishment $est): array
    {
        $s = array_merge(self::DEFAULTS, $est->settings['loyalty']['referral'] ?? []);
        $s['on'] = (bool) $s['on'];
        $s['reward'] = isset(self::REWARDS[$s['reward']]) ? $s['reward'] : 'fixed';
        foreach (['points', 'days', 'new_bonus', 'monthly_cap'] as $k) {
            $s[$k] = max(0, (int) $s[$k]);
        }
        foreach (['pct', 'min_order', 'cashout_value'] as $k) {
            $s[$k] = max(0.0, (float) $s[$k]);
        }
        $s['cashout'] = (bool) $s['cashout'];
        $s['cashout_to'] = isset(self::CASHOUT_TO[$s['cashout_to']]) ? $s['cashout_to'] : 'both';
        $s['cashout_min'] = max(1, (int) $s['cashout_min']);

        return $s;
    }

    /** البرنامج يعمل: الولاء مفعّل والإحالة مفعّلة */
    public static function on(?Establishment $est): bool
    {
        return $est && Loyalty::enabled($est) && self::settings($est)['on'];
    }

    /** رمز إحالة العميل (يُنشأ عند أول طلب) */
    public static function codeFor(Party $party): string
    {
        if ($party->referral_code) {
            return $party->referral_code;
        }
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Party::where('establishment_id', $party->establishment_id)->where('referral_code', $code)->exists());
        $party->forceFill(['referral_code' => $code])->saveQuietly();

        return $code;
    }

    public static function normalize(?string $code): ?string
    {
        $code = strtoupper(preg_replace('/\s+/u', '', (string) $code));
        // رابط الإحالة الكامل ممسوحًا من QR: الرمز من ‎?r=
        if (preg_match('/[?&]R=([A-Z0-9-]{3,20})/', $code, $m)) {
            $code = $m[1];
        }

        return $code !== '' && strlen($code) <= 20 ? $code : null;
    }

    /** صاحب الرمز: رمز الإحالة أو رقم العميل على بطاقته */
    public static function find(int $estId, ?string $code): ?Party
    {
        $code = self::normalize($code);
        if (! $code) {
            return null;
        }

        return Party::where('establishment_id', $estId)->where('is_customer', true)
            ->where(fn ($q) => $q->where('referral_code', $code)->orWhere('code', $code))->first();
    }

    /** الاسم مختصرًا للمشتري: «أحمد م.» */
    public static function maskedName(Party $p): string
    {
        $parts = preg_split('/\s+/u', trim((string) $p->name)) ?: [];
        $first = $parts[0] ?? '';
        $tail = count($parts) > 1 ? (string) end($parts) : '';
        $tail = mb_strlen($tail) > 3 && str_starts_with($tail, 'ال') ? mb_substr($tail, 2) : $tail; // «العلي» ← «ع.»
        $last = $tail !== '' ? mb_substr($tail, 0, 1).'.' : '';

        return trim($first.' '.$last) ?: __('عميل');
    }

    /** رابط الإحالة في متجر المنشأة الأساسي (أو null بلا متجر) */
    public static function link(Party $party): ?string
    {
        $store = OnlineStore::where('establishment_id', $party->establishment_id)->where('is_active', true)->orderBy('id')->first();

        return $store ? \App\Support\StoreDomain::route('store.show', $store->slug).'?r='.self::codeFor($party) : null;
    }

    /** جملة المكافأة للعميل في بطاقته وحسابه */
    public static function pitch(Establishment $est): string
    {
        $s = self::settings($est);
        $pct = rtrim(rtrim(number_format($s['pct'], 2), '0'), '.');
        $text = match ($s['reward']) {
            'fixed' => __('تكسب :n نقطة عن كل صديق جديد يطلب من المتجر برابطك أو ببطاقتك.', ['n' => number_format($s['points'])]),
            'first_pct' => __('تكسب نقاطًا بقيمة :pct% من أول طلب لكل صديق جديد يطلب برابطك أو ببطاقتك.', ['pct' => $pct]),
            default => __('تكسب نقاطًا بقيمة :pct% من طلبات كل صديق جديد خلال :days يومًا من أول طلب.', ['pct' => $pct, 'days' => $s['days']]),
        };

        return $s['new_bonus'] > 0 ? $text.' '.trans_choice('{1} ويحصل صديقك على نقطة واحدة ترحيبًا.|{2} ويحصل صديقك على نقطتين ترحيبًا.|[3,10] ويحصل صديقك على :count نقاط ترحيبًا.|[11,*] ويحصل صديقك على :count نقطة ترحيبًا.', $s['new_bonus'], ['count' => number_format($s['new_bonus'])]) : $text;
    }

    private static function cookieName(OnlineStore $store): string
    {
        return 'rref_'.$store->id;
    }

    /** زيارة بـ ‎?r=: الرمز يُحفظ في كوكي المتجر */
    public static function track(Request $request, OnlineStore $store): void
    {
        $code = self::normalize($request->query('r'));
        if ($code && self::on($store->establishment) && self::find($store->establishment_id, $code)) {
            Cookie::queue(self::cookieName($store), $code, self::COOKIE_DAYS * 24 * 60);
        }
    }

    public static function fromCookie(Request $request, OnlineStore $store): ?string
    {
        return self::normalize($request->cookie(self::cookieName($store)));
    }

    /**
     * فحص الرمز لمشترٍ (لصفحة الدفع وللطلب).
     *
     * @return array{ok: bool, party: ?Party, message: string}
     */
    public static function check(Establishment $est, ?string $code, ?Party $buyer): array
    {
        $fail = fn (string $m) => ['ok' => false, 'party' => null, 'message' => $m];
        if (! self::on($est)) {
            return $fail(__('برنامج الإحالة غير متاح في هذا المتجر.'));
        }
        $referrer = self::find($est->id, $code);
        if (! $referrer) {
            return $fail(__('لم نجد بطاقة عميل أو رمز إحالة بهذا الرقم.'));
        }
        if ($buyer && ($buyer->id === $referrer->id || self::samePhone($buyer->phone, $referrer->phone))) {
            return $fail(__('هذه بطاقتك أنت — شاركها مع غيرك ليكسبوا لك النقاط.'));
        }
        if ($buyer && $buyer->referred_by_id && (int) $buyer->referred_by_id !== $referrer->id) {
            return $fail(__('حسابك مسجّل بإحالة سابقة من عميل آخر.'));
        }
        if ($buyer && ! $buyer->referred_by_id && ! self::isNew($buyer)) {
            return $fail(__('الإحالة للعملاء الجدد فقط، ولك طلبات سابقة في المتجر.'));
        }

        return ['ok' => true, 'party' => $referrer, 'message' => __('ستذهب مكافأة هذا الطلب إلى :name صاحب البطاقة.', ['name' => self::maskedName($referrer)])];
    }

    private static function samePhone(?string $a, ?string $b): bool
    {
        $a = $a ? (\App\Support\Countries::normalize($a) ?? $a) : null;
        $b = $b ? (\App\Support\Countries::normalize($b) ?? $b) : null;

        return $a !== null && $a === $b;
    }

    /** عميل جديد: لا طلب مكتمل ولا فاتورة سابقة */
    public static function isNew(Party $p, ?int $exceptOrder = null): bool
    {
        return ! Invoice::where('party_id', $p->id)->exists()
            && ! OnlineOrder::where('party_id', $p->id)->where('status', 'completed')->when($exceptOrder, fn ($q) => $q->whereKeyNot($exceptOrder))->exists();
    }

    /** يُسند الطلب للمحيل عند إنشائه (داخل معاملة الطلب). الرمز غير الصالح لا يوقف الطلب */
    public static function attach(OnlineOrder $order, Party $buyer, ?string $code, Establishment $est): void
    {
        // العميل المُحال سابقًا يبقى لمحيله في طلباته التالية (لمكافأة المدة) ولو بلا رمز
        if (! $code && $buyer->referred_by_id && ($prev = Party::find($buyer->referred_by_id))) {
            $code = $prev->referral_code ?: $prev->code;
        }
        if (! $code || ! ($r = self::check($est, $code, $buyer))['ok']) {
            return;
        }
        $order->forceFill(['referrer_party_id' => $r['party']->id])->save();
        if (! $buyer->referred_by_id) {
            $buyer->forceFill(['referred_by_id' => $r['party']->id, 'referred_at' => now()])->save();
        }
    }

    /** المكافأة عند اكتمال الطلب (داخل معاملة الفاتورة) */
    public function reward(OnlineOrder $order, User $user): int
    {
        if (! $order->referrer_party_id) {
            return 0;
        }
        $est = Establishment::find($order->establishment_id);
        $referrer = Party::find($order->referrer_party_id);
        $buyer = Party::find($order->party_id);
        if (! $referrer || ! $buyer || ! self::on($est) || (int) $buyer->referred_by_id !== $referrer->id) {
            return 0;
        }
        $s = self::settings($est);
        $pointValue = Loyalty::settings($est)['point_value'];
        $sales = (float) $order->subtotal;
        $first = ! OnlineOrder::where('party_id', $buyer->id)->where('referrer_party_id', $referrer->id)->where('status', 'completed')->whereKeyNot($order->id)->exists();
        $byPct = (int) floor(round($sales * $s['pct'] / 100 / max($pointValue, 0.0001), 4));
        $points = $sales + 0.004 < $s['min_order'] ? 0 : match ($s['reward']) {
            'fixed' => $first ? $s['points'] : 0,
            'first_pct' => $first ? $byPct : 0,
            'period_pct' => $buyer->referred_at && $buyer->referred_at->copy()->addDays($s['days'])->isFuture() ? $byPct : 0,
        };
        if ($points > 0 && $s['monthly_cap'] > 0) {
            $since = now(config('app.display_timezone'))->startOfMonth()->tz(config('app.timezone'));
            $used = (int) LoyaltyTransaction::where('party_id', $referrer->id)->whereIn('type', ['referral', 'referral_reverse'])->where('created_at', '>=', $since)->sum('points');
            $points = max(0, min($points, $s['monthly_cap'] - $used));
        }
        $loyalty = app(Loyalty::class);
        if ($points > 0) {
            $loyalty->forOrder($referrer, 'referral', $points, $order, $user, __('من :name', ['name' => self::maskedName($buyer)]));
            $order->forceFill(['referral_points' => $points])->save();
        }
        if ($first && $s['new_bonus'] > 0 && $sales + 0.004 >= $s['min_order']) {
            $loyalty->forOrder($buyer, 'referral_bonus', $s['new_bonus'], $order, $user, __('بإحالة من :name', ['name' => self::maskedName($referrer)]));
        }

        return $points;
    }

    /** المرتجع من فاتورة طلب مُحال: يسحب حصته من المحيل (ومن ترحيب العميل الجديد) */
    public function reverse(Invoice $note, Invoice $original, User $user): int
    {
        $order = OnlineOrder::where('invoice_id', $original->id)->whereNotNull('referrer_party_id')->first();
        if (! $order || (float) $original->total <= 0) {
            return 0;
        }
        $share = min(1, abs((float) $note->total) / (float) $original->total);
        $taken = 0;
        foreach (LoyaltyTransaction::where('online_order_id', $order->id)->whereIn('type', ['referral', 'referral_bonus'])->get() as $tx) {
            $already = -(int) LoyaltyTransaction::where('online_order_id', $order->id)->where('party_id', $tx->party_id)->where('type', 'referral_reverse')->sum('points');
            $points = min($tx->points - $already, (int) round($tx->points * $share));
            if ($points <= 0) {
                continue;
            }
            app(Loyalty::class)->forOrder(Party::find($tx->party_id), 'referral_reverse', -$points, $order, $user,
                __('مرتجع :note', ['note' => $note->number]), (float) $tx->unit_value);
            $taken += $points;
        }

        return $taken;
    }

    /**
     * تقرير المحيلين: العملاء الجدد، والطلبات المكتملة ومبيعاتها، وصافي النقاط.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function report(int $estId, int $limit = 20)
    {
        $points = LoyaltyTransaction::where('establishment_id', $estId)->whereIn('type', ['referral', 'referral_reverse'])
            ->selectRaw('party_id, sum(points) as points')->groupBy('party_id')->pluck('points', 'party_id');
        $orders = OnlineOrder::where('establishment_id', $estId)->where('status', 'completed')->whereNotNull('referrer_party_id')
            ->selectRaw('referrer_party_id, count(*) as n, sum(subtotal) as sales')->groupBy('referrer_party_id')->get()->keyBy('referrer_party_id');
        $joined = Party::where('establishment_id', $estId)->whereNotNull('referred_by_id')
            ->selectRaw('referred_by_id, count(*) as n')->groupBy('referred_by_id')->pluck('n', 'referred_by_id');
        $ids = $joined->keys()->merge($orders->keys())->unique();

        return Party::whereIn('id', $ids)->get(['id', 'public_id', 'name', 'phone', 'referral_code'])->map(fn (Party $p) => (object) [
            'party' => $p,
            'customers' => (int) ($joined[$p->id] ?? 0),
            'orders' => (int) ($orders[$p->id]->n ?? 0),
            'sales' => round((float) ($orders[$p->id]->sales ?? 0), 2),
            'points' => (int) ($points[$p->id] ?? 0),
        ])->sortByDesc(fn ($r) => [$r->sales, $r->customers])->take($limit)->values();
    }

    /** أرقام البطاقات العلوية للإحالة */
    public static function totals(int $estId): array
    {
        return [
            'referred' => Party::where('establishment_id', $estId)->whereNotNull('referred_by_id')->count(),
            'sales' => round((float) OnlineOrder::where('establishment_id', $estId)->where('status', 'completed')->whereNotNull('referrer_party_id')->sum('subtotal'), 2),
            'points' => (int) DB::table('loyalty_transactions')->where('establishment_id', $estId)->whereIn('type', ['referral', 'referral_reverse'])->sum('points'),
        ];
    }
}
