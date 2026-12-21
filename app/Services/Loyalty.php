<?php

namespace App\Services;

use App\Accounting\Ledger;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Addons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * برنامج ولاء النقاط.
 * - الكسب: كل ريال مدفوع (غير النقاط) يعطي earn_rate نقطة، على فواتير العملاء المسجلين فقط.
 * - الاستبدال: طريقة دفع «نقاط» بقيمة point_value للنقطة، بحد أدنى للرصيد وحد أقصى % من الفاتورة.
 *   الفاتورة تبقى بسعرها والضريبة كاملة (النقاط وسيلة سداد)، والقيمة تُقفل من التزام النقاط.
 * - المرتجع: يلغي النقاط المكتسبة بنسبة المرتجع، ويرجّع النقاط المستبدلة بنسبتها (قبل النقد).
 * - الانتهاء: كل إضافة تنتهي بعد expiry_months، والخصومات تستهلك الأقرب انتهاءً أولًا.
 * القيد: الكسب من ح/مصروف الولاء إلى ح/التزام النقاط، والاستبدال من الالتزام إلى ح/العملاء.
 */
class Loyalty
{
    public const DEFAULTS = [
        'enabled' => false,
        'earn_rate' => 1,       // نقاط لكل ريال
        'point_value' => 0.05,  // ريال لكل نقطة
        'min_redeem' => 100,    // أقل رصيد يسمح بالاستبدال
        'max_redeem_pct' => 50, // أقصى نسبة من الفاتورة تُسدّد بالنقاط
        'expiry_months' => 12,  // 0 = لا تنتهي
        'birthday_points' => 0, // هدية عيد الميلاد (0 = بدون)
        'goal_amount' => 0,     // هدف الشراء القديم (هدف واحد)، والجديد قائمة goals: انظر CustomerGoals
        'goal_period' => 'month',
        'goal_reward_type' => 'points',
        'goal_reward' => 0,
        'signup_points' => 0,   // مكافأة أول ربط بالمتجر (0 = بدون)
        'categories' => [],     // نقاط لكل ريال للتصنيف {category_id: rate}
        'products' => [],       // نقاط لكل ريال للصنف {product_id: rate}، تغلب التصنيف
    ];

    public const MAX_BOOSTS = 10;

    public static function settings(Establishment $est): array
    {
        $s = array_merge(self::DEFAULTS, $est->settings['loyalty'] ?? []);
        $s['enabled'] = (bool) $s['enabled'];
        foreach (['earn_rate', 'point_value', 'goal_amount', 'goal_reward'] as $k) {
            $s[$k] = (float) $s[$k];
        }
        foreach (['min_redeem', 'max_redeem_pct', 'expiry_months', 'birthday_points', 'signup_points'] as $k) {
            $s[$k] = (int) $s[$k];
        }
        foreach (['categories', 'products'] as $k) {
            $s[$k] = collect((array) $s[$k])->mapWithKeys(fn ($v, $id) => [(int) $id => (float) $v])->all();
        }
        $s['boosts'] = self::boosts($est);

        return $s;
    }

    public const MAX_TIERS = 5;

    /**
     * مستويات العملاء (فضي، ذهبي…) حسب مشترياتهم في آخر 12 شهرًا: خصم تلقائي على الفاتورة ومضاعف للنقاط.
     *
     * @return list<array{key: string, name: string, min: float, discount: float, multiplier: float}> مرتبة تصاعديًا بالحد الأدنى
     */
    public static function tiers(Establishment $est): array
    {
        if (! Addons::on($est, 'loyalty')) {
            return [];
        }

        return collect($est->settings['loyalty']['tiers'] ?? [])->map(fn ($t) => [
            'key' => (string) $t['key'], 'name' => (string) $t['name'], 'min' => (float) $t['min'],
            'discount' => (float) ($t['discount'] ?? 0), 'multiplier' => max(1, (float) ($t['multiplier'] ?? 1)),
        ])->sortBy('min')->values()->all();
    }

    /**
     * فترات مضاعفة النقاط (مثل «أسبوع الافتتاح ×2»): من تاريخ إلى تاريخ، وفي أيام محددة من الأسبوع اختياريًا.
     *
     * @return list<array{key: string, name: string, from: string, to: string, multiplier: float, days: list<int>}> مرتبة بالبداية
     */
    public static function boosts(Establishment $est): array
    {
        return collect($est->settings['loyalty']['boosts'] ?? [])->map(fn ($b) => [
            'key' => (string) $b['key'], 'name' => (string) $b['name'], 'from' => (string) $b['from'], 'to' => (string) $b['to'],
            'multiplier' => max(1, (float) ($b['multiplier'] ?? 1)), 'days' => array_values(array_map('intval', (array) ($b['days'] ?? []))),
        ])->sortBy('from')->values()->all();
    }

    /** أعلى فترة مضاعفة سارية في هذا الوقت (null = لا شيء) — الأيام 0 = الأحد حتى 6 = السبت */
    public static function boostAt(array $s, $at = null): ?array
    {
        $at = ($at ? \Illuminate\Support\Carbon::parse($at) : now())->tz(config('app.display_timezone'));
        $date = $at->toDateString();

        return collect($s['boosts'] ?? [])->filter(fn ($b) => $b['multiplier'] > 1 && $b['from'] <= $date && $date <= $b['to']
            && (! $b['days'] || in_array($at->dayOfWeek, $b['days'], true)))->sortByDesc('multiplier')->first();
    }

    /** نقاط لكل ريال لهذا السطر: نسبة الصنف، وإلا التصنيف، وإلا العامة */
    /** نسبة الصنف، ثم أول تصنيف له نسبة (الأساسي ثم الإضافية، TAS-3751)، ثم العامة */
    public static function rateFor(array $s, ?int $productId, int|array|null $categoryIds): float
    {
        foreach ((array) $categoryIds as $c) {
            if (isset($s['categories'][$c])) {
                return $s['products'][$productId] ?? $s['categories'][$c];
            }
        }

        return $s['products'][$productId] ?? $s['earn_rate'];
    }

    /**
     * نقاط الفاتورة (الحساب نفسه في معاينة نقطة البيع والمتجر): متوسط نقاط الريال موزونًا بأسطرها،
     * على المدفوع بغير النقاط، × مضاعف المستوى × أعلى مضاعف فترة ساري وقت الفاتورة.
     */
    public static function forInvoice(Invoice $invoice, Establishment $est, float $tierMultiplier = 1): int
    {
        $s = self::settings($est);
        $items = $invoice->items()->with('product:id,parent_id,category_id')->get(['id', 'product_id', 'line_total']);
        $gross = (float) $items->sum('line_total');
        $rate = $gross > 0 ? $items->sum(fn ($i) => (float) $i->line_total * self::rateFor($s, $i->product_id, $i->product?->allCategoryIds())) / $gross : $s['earn_rate'];
        $byPoints = (float) $invoice->payments()->where('method', 'points')->sum('amount');
        $boost = self::boostAt($s, $invoice->created_at)['multiplier'] ?? 1;

        return (int) floor(round(max(0, (float) $invoice->total - $byPoints) * $rate * $tierMultiplier * $boost, 4));
    }

    /** صافي مشتريات العملاء في آخر 12 شهرًا (المبيعات ناقص المرتجعات) @return array<int, float> */
    public static function yearSpend(int $establishmentId, ?array $partyIds = null, ?int $exceptInvoice = null): array
    {
        return Invoice::where('establishment_id', $establishmentId)->where('status', 'issued')->whereIn('kind', ['sale', 'credit_note'])
            ->whereNotNull('party_id')->when($partyIds !== null, fn ($q) => $q->whereIn('party_id', $partyIds ?: [0]))
            ->when($exceptInvoice, fn ($q) => $q->whereKeyNot($exceptInvoice))
            ->where('created_at', '>=', now()->subYear())
            ->groupBy('party_id')->selectRaw("party_id, SUM(CASE WHEN kind = 'sale' THEN total ELSE -total END) spend")
            ->pluck('spend', 'party_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** أعلى مستوى بلغته المشتريات */
    public static function tierOf(array $tiers, float $spend): ?array
    {
        return collect($tiers)->filter(fn ($t) => $spend + 0.004 >= $t['min'])->last();
    }

    public static function tierFor(Party $party, ?Establishment $est = null, ?int $exceptInvoice = null): ?array
    {
        $tiers = self::tiers($est ?? Establishment::find($party->establishment_id));
        if (! $tiers || ! $party->is_customer) {
            return null;
        }

        return self::tierOf($tiers, self::yearSpend($party->establishment_id, [$party->id], $exceptInvoice)[$party->id] ?? 0.0);
    }

    /** خصم المستوى عرضًا ترويجيًا غير محفوظ (نسبة على كل الأصناف) يتنافس مع العروض الأخرى على الأفضل للعميل */
    public static function tierPromotion(?Party $party, Establishment $est): ?Promotion
    {
        $tier = $party ? self::tierFor($party, $est) : null;

        return $tier && $tier['discount'] > 0
            ? new Promotion(['name' => __('خصم :tier', ['tier' => $tier['name']]), 'type' => 'percent', 'value' => $tier['discount'], 'scope' => 'all', 'is_active' => true])
            : null;
    }

    public static function enabled(Establishment $est): bool
    {
        $s = self::settings($est);

        return $s['enabled'] && $s['point_value'] > 0 && Addons::on($est, 'loyalty');
    }

    /** أقصى مبلغ يُسدد بالنقاط لهذا العميل في فاتورة بهذا الإجمالي */
    public function redeemable(?Party $party, float $total, Establishment $est): float
    {
        $s = self::settings($est);
        if (! $party || ! self::enabled($est) || $party->loyalty_points < max(1, $s['min_redeem'])) {
            return 0;
        }

        return round(min($party->loyalty_points * $s['point_value'], $total * $s['max_redeem_pct'] / 100), 2);
    }

    /** يتحقق من مبلغ الدفع بالنقاط ويرجع عدد النقاط اللي تنخصم */
    public function pointsFor(?Party $party, float $amount, float $total, Establishment $est): int
    {
        $s = self::settings($est);
        if (! self::enabled($est)) {
            throw ValidationException::withMessages(['payments' => __('برنامج الولاء غير مفعّل.')]);
        }
        if (! $party) {
            throw ValidationException::withMessages(['payments' => __('الدفع بالنقاط يحتاج اختيار العميل.')]);
        }
        if ($party->loyalty_points < max(1, $s['min_redeem'])) {
            throw ValidationException::withMessages(['payments' => __('أقل رصيد للاستبدال :min نقطة (رصيد العميل :points).', ['min' => $s['min_redeem'], 'points' => $party->loyalty_points])]);
        }
        $max = $this->redeemable($party, $total, $est);
        if ($amount - $max > 0.004) {
            throw ValidationException::withMessages(['payments' => __('أقصى ما يُسدّد بالنقاط في هذه الفاتورة :max.', ['max' => number_format($max, 2)])]);
        }

        return min($party->loyalty_points, (int) ceil(round($amount / $s['point_value'], 4)));
    }

    public function redeem(Invoice $invoice, Party $party, float $amount, User $user): void
    {
        $est = $invoice->establishment ?? Establishment::find($invoice->establishment_id);
        $points = $this->pointsFor($party->fresh(), $amount, abs((float) $invoice->total), $est);
        $this->record($party, 'redeem', -$points, $amount, $user, $invoice);
    }

    /** نقاط الفاتورة: على المبلغ المدفوع بغير النقاط */
    public function earn(Invoice $invoice, User $user): int
    {
        $party = $invoice->party_id ? Party::find($invoice->party_id) : null;
        $est = Establishment::find($invoice->establishment_id);
        if (! $party || ! $party->is_customer || ! self::enabled($est)) {
            return 0;
        }
        $s = self::settings($est);
        // مضاعف المستوى بمشتريات ما قبل هذه الفاتورة
        $points = self::forInvoice($invoice, $est, self::tierFor($party, $est, $invoice->id)['multiplier'] ?? 1);
        if ($points <= 0) {
            return 0;
        }
        $this->record($party, 'earn', $points, $points * $s['point_value'], $user, $invoice, $s['point_value'], $this->expiry($s));

        return $points;
    }

    /**
     * المرتجع: يلغي حصة المرتجع من النقاط المكتسبة على الأصل.
     * يرجع مبلغ النقاط المستبدلة اللي يُرد للعميل نقاطًا (والباقي بطريقة الرد المختارة).
     */
    public function pointsRefundShare(Invoice $original, float $returnTotal): float
    {
        $used = (float) $original->payments()->where('method', 'points')->sum('amount');
        if ($used < 0.005 || (float) $original->total <= 0) {
            return 0;
        }
        $already = (float) LoyaltyTransaction::where('type', 'refund')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->select('id'))->sum('value');

        return round(max(0, min($used - $already, $used * $returnTotal / (float) $original->total, $returnTotal)), 2);
    }

    public function refund(Invoice $note, Party $party, float $amount, User $user): void
    {
        $original = Invoice::find($note->original_invoice_id);
        $redeemed = LoyaltyTransaction::where('invoice_id', $original?->id)->where('type', 'redeem')->first();
        // نفس سعر النقطة وقت الاستبدال
        $unit = $redeemed && $redeemed->points ? (float) $redeemed->value / abs($redeemed->points) : self::settings(Establishment::find($note->establishment_id))['point_value'];
        $points = (int) round($amount / max($unit, 0.0001));
        $s = self::settings(Establishment::find($note->establishment_id));
        $this->record($party, 'refund', $points, $amount, $user, $note, $unit, $this->expiry($s));
    }

    public function reverseEarned(Invoice $note, Invoice $original, User $user): int
    {
        $earned = LoyaltyTransaction::where('invoice_id', $original->id)->where('type', 'earn')->first();
        if (! $earned || ! $original->party_id || (float) $original->total <= 0) {
            return 0;
        }
        $already = -(int) LoyaltyTransaction::where('type', 'reverse')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->select('id'))->sum('points');
        $byPoints = (float) $original->payments()->where('method', 'points')->sum('amount');
        $base = max(0.01, (float) $original->total - $byPoints);
        // حصة المرتجع من الجزء المدفوع بغير النقاط (هو اللي كسب نقاط)
        $cashPart = (float) $note->total - (float) $note->payments()->where('method', 'points')->sum('amount');
        $points = min($earned->points - $already, (int) round($earned->points * min(1, $cashPart / $base)));
        if ($points <= 0) {
            return 0;
        }
        // ممكن الرصيد يصير سالب لو العميل صرف النقاط قبل المرتجع؛ يتغطى من كسبه القادم
        $this->record(Party::find($original->party_id), 'reverse', -$points, $points * (float) $earned->unit_value, $user, $note);

        return $points;
    }

    public function adjust(Party $party, int $points, string $note, User $user): LoyaltyTransaction
    {
        $est = Establishment::find($party->establishment_id);
        $s = self::settings($est);
        if ($points === 0) {
            throw ValidationException::withMessages(['points' => __('اكتب عدد النقاط.')]);
        }
        if ($points < 0 && $party->loyalty_points + $points < 0) {
            throw ValidationException::withMessages(['points' => __('رصيد العميل :points نقطة فقط.', ['points' => $party->loyalty_points])]);
        }

        return DB::transaction(fn () => $this->record($party, 'adjust', $points, abs($points) * $s['point_value'], $user, null, $s['point_value'], $this->expiry($s), $note));
    }

    /** ينهي النقاط اللي فات تاريخها (أمر loyalty:expire يوميًا) */
    public function expire(?int $establishmentId = null): int
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $count = 0;
        LoyaltyTransaction::where('remaining', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', $today)
            ->when($establishmentId, fn ($q) => $q->where('establishment_id', $establishmentId))
            ->orderBy('id')->get()->groupBy('party_id')
            ->each(function ($lots, $partyId) use (&$count) {
                DB::transaction(function () use ($lots, $partyId, &$count) {
                    $party = Party::lockForUpdate()->find($partyId);
                    // الدفعات بعد القفل: استبدال تزامن مع الأمر استهلكها فلا تُخصم مرتين (BUG-4339)
                    $lots = LoyaltyTransaction::whereKey($lots->modelKeys())->where('remaining', '>', 0)->lockForUpdate()->get();
                    if ($lots->isEmpty()) {
                        return;
                    }
                    $points = (int) $lots->sum('remaining');
                    $value = round($lots->sum(fn ($l) => $l->remaining * (float) $l->unit_value), 2);
                    $lots->each(fn ($l) => $l->update(['remaining' => 0]));
                    $party->decrement('loyalty_points', $points);
                    $tx = LoyaltyTransaction::create([
                        'establishment_id' => $party->establishment_id, 'party_id' => $party->id, 'type' => 'expire',
                        'points' => -$points, 'value' => $value, 'balance_after' => $party->loyalty_points,
                        'note' => 'انتهاء '.$lots->count().' دفعة نقاط',
                    ]);
                    Ledger::queue($tx);
                    $count += $points;
                });
            });

        return $count;
    }

    /**
     * هدية عيد الميلاد (أمر loyalty:birthday يوميًا): العملاء الأفراد اللي عيدهم اليوم ياخذون birthday_points نقطة،
     * مرة وحدة في السنة (مصروف ولاء ↔ التزام النقاط، وتنتهي مثل باقي النقاط).
     */
    public function birthdayGifts(?int $establishmentId = null): int
    {
        $year = now(config('app.display_timezone'))->year;
        $count = 0;
        Establishment::when($establishmentId, fn ($q) => $q->whereKey($establishmentId))->get()
            ->each(function (Establishment $est) use ($year, &$count) {
                $s = self::settings($est);
                if (! self::enabled($est) || $s['birthday_points'] <= 0) {
                    return;
                }
                Birthdays::upcoming($est->id, 0)->each(function ($r) use ($s, $year, &$count) {
                    $party = $r['party'];
                    if (self::birthdayGift($party->id, $year)) {
                        return;
                    }
                    DB::transaction(fn () => $this->record($party, 'birthday', $s['birthday_points'], $s['birthday_points'] * $s['point_value'],
                        null, null, $s['point_value'], $this->expiry($s), 'هدية عيد الميلاد '.$year));
                    $count++;
                });
            });

        return $count;
    }

    /** مكافأة التسجيل: أول ربط لحساب العميل الموحّد بالمتجر، مرة واحدة لكل عميل (0 = لا شيء) */
    public function signup(Party $party): int
    {
        $est = Establishment::find($party->establishment_id);
        $s = self::settings($est);
        if (! self::enabled($est) || $s['signup_points'] <= 0 || ! $party->is_customer
            || LoyaltyTransaction::where('party_id', $party->id)->where('type', 'signup')->exists()) {
            return 0;
        }
        $this->record($party, 'signup', $s['signup_points'], $s['signup_points'] * $s['point_value'], null, null, $s['point_value'], $this->expiry($s), 'مكافأة التسجيل في المتجر');

        return $s['signup_points'];
    }

    /** مكافأة هدف الشراء بنقاط (بلا فاتورة: قيد مستقل مصروف ولاء ↔ التزام) */
    public function goalPoints(Party $party, int $points, string $note, User $user): LoyaltyTransaction
    {
        $s = self::settings(Establishment::find($party->establishment_id));

        return $this->record($party, 'goal', $points, $points * $s['point_value'], $user, null, $s['point_value'], $this->expiry($s), $note);
    }

    /**
     * نقاط مرتبطة بطلب إلكتروني بلا فاتورة (الإحالة TAS-2974): قيد مستقل مصروف ولاء ↔ التزام.
     * السحب ($points سالب) بسعر النقطة وقت المنح.
     */
    public function forOrder(Party $party, string $type, int $points, OnlineOrder $order, ?User $user, string $note, ?float $unit = null): LoyaltyTransaction
    {
        $s = self::settings(Establishment::find($party->establishment_id));
        $unit ??= $s['point_value'];

        return $this->record($party, $type, $points, abs($points) * $unit, $user, null, $unit, $this->expiry($s), $note, ['online_order_id' => $order->id]);
    }

    /**
     * تحويل نقاط إلى مال (رصيد شراء أو سحب نقدي، TAS-2974): تُخصم بقيمتها في الالتزام (الدفعات الأقرب انتهاءً أولًا)
     * فيعكس القيد المصروف بتلك القيمة، ثم يُقيَّد المبلغ المصروف فعلًا على مصروف الولاء في حركة البطاقة أو الصندوق.
     */
    public function cashout(Party $party, int $points, ?User $user, string $note): LoyaltyTransaction
    {
        $party = Party::lockForUpdate()->find($party->id);
        if ($points <= 0 || $party->loyalty_points < $points) {
            throw ValidationException::withMessages(['points' => __('رصيد العميل :points نقطة فقط.', ['points' => $party->loyalty_points])]);
        }
        $left = $points;
        $value = 0.0;
        foreach (LoyaltyTransaction::where('party_id', $party->id)->where('remaining', '>', 0)
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get() as $lot) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $lot->remaining);
            $value += $take * (float) $lot->unit_value;
            $left -= $take;
        }

        return $this->record($party, 'cashout', -$points, $value, $user, null, 0, null, $note);
    }

    /** هدية عيد الميلاد لهذا العميل في السنة (أو null) */
    public static function birthdayGift(int $partyId, int $year): ?LoyaltyTransaction
    {
        return LoyaltyTransaction::where('party_id', $partyId)->where('type', 'birthday')->where('note', 'هدية عيد الميلاد '.$year)->first();
    }

    /** التزام النقاط القائم: قيمة كل الدفعات غير المستهلكة */
    public static function liability(int $establishmentId): float
    {
        return round((float) LoyaltyTransaction::where('establishment_id', $establishmentId)->where('remaining', '>', 0)
            ->sum(DB::raw('remaining * unit_value')), 2);
    }

    private function expiry(array $s): ?string
    {
        return $s['expiry_months'] > 0 ? now(config('app.display_timezone'))->addMonthsNoOverflow($s['expiry_months'])->toDateString() : null;
    }

    private function record(Party $party, string $type, int $points, float $value, ?User $user, ?Invoice $invoice, float $unit = 0, ?string $expires = null, ?string $note = null, array $extra = []): LoyaltyTransaction
    {
        $party = Party::lockForUpdate()->find($party->id);
        // التحقق قبل البيع قرأ الرصيد بلا قفل: بيعان متزامنان لنفس العميل لا يصرفان النقاط نفسها مرتين
        if ($type === 'redeem' && $party->loyalty_points < -$points) {
            throw ValidationException::withMessages(['payments' => __('تغيّر رصيد العميل أثناء العملية ولم يعد يكفي (المتاح :balance). أعد المحاولة.', ['balance' => $party->loyalty_points])]);
        }
        // والخصم اليدوي كذلك (اللوحة أو الواجهة البرمجية): خصمان متزامنان لا يجعلان الرصيد سالبًا
        if ($type === 'adjust' && $points < 0 && $party->loyalty_points + $points < 0) {
            throw ValidationException::withMessages(['points' => __('رصيد العميل :points نقطة فقط.', ['points' => $party->loyalty_points])]);
        }
        if ($points < 0) {
            $this->consume($party, -$points);
        }
        $party->increment('loyalty_points', $points);

        $tx = LoyaltyTransaction::create([
            'establishment_id' => $party->establishment_id, 'party_id' => $party->id, 'invoice_id' => $invoice?->id,
            'type' => $type, 'points' => $points, 'value' => round($value, 2),
            'unit_value' => $points > 0 ? $unit : 0, 'remaining' => $points > 0 ? $points : 0,
            'expires_on' => $points > 0 ? $expires : null, 'balance_after' => $party->loyalty_points,
            'note' => $note, 'user_id' => $user?->id,
        ] + $extra);
        if (! $invoice) {
            Ledger::queue($tx); // نقاط الفواتير داخل قيد الفاتورة
        }

        return $tx;
    }

    /** يستهلك الدفعات الأقرب انتهاءً أولًا (اللي بدون انتهاء آخرًا) */
    private function consume(Party $party, int $points): void
    {
        $lots = LoyaltyTransaction::where('party_id', $party->id)->where('remaining', '>', 0)
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get();
        foreach ($lots as $lot) {
            if ($points <= 0) {
                break;
            }
            $take = min($points, $lot->remaining);
            $lot->decrement('remaining', $take);
            $points -= $take;
        }
    }
}
