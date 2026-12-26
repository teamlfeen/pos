<?php

namespace App\Services;

use App\Models\CustomerGoalReward;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Addons;
use App\Support\StoreDomain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * أهداف الشراء (ضمن برنامج الولاء): أكثر من هدف، لكلٍّ مبلغه وفترته ومكافأته.
 * الفترة: شهري/سنوي/تراكمي (كلما بلغت المشتريات المبلغ يُكافأ مرة)، أو فترة محددة بتاريخين، أو على الفاتورة الواحدة (فاتورة تبلغ المبلغ تُكافأ مرة).
 * المكافأة: نقاط ولاء (مصروف ولاء ↔ التزام النقاط) أو قسيمة شرائية (مصروف تسويق ↔ التزام البطاقات)،
 * أو صنف مجاني (TAS-3407): مكافأة معلّقة يستبدلها العميل في نقطة البيع بسطر بلا سعر (redeem داخل معاملة الفاتورة).
 * المشتريات = فواتير البيع ناقص إشعارات المرتجع في الفترة.
 */
class CustomerGoals
{
    public const PERIODS = ['month' => 'شهريًا', 'year' => 'سنويًا', 'lifetime' => 'تراكمي', 'range' => 'فترة محددة', 'invoice' => 'على الفاتورة الواحدة'];

    /** ما يُعدّ نحو الهدف: مبلغ المشتريات، أو بطاقة أختام بالزيارات (فاتورة = ختم)، أو بالأصناف (قطعة = ختم) */
    public const METRICS = ['spend' => 'مبلغ المشتريات', 'visits' => 'بطاقة أختام: الزيارات', 'items' => 'بطاقة أختام: الأصناف'];

    public const MAX_PER_INVOICE = 10;

    public const TYPES = ['points', 'voucher', 'item'];

    public const MAX_GOALS = 10;

    /** كل الأهداف المحفوظة (والهدف الوحيد القديم يصير g1) */
    public static function all(Establishment $est): array
    {
        $s = Loyalty::settings($est);
        $goals = $s['goals'] ?? null;
        if ($goals === null) {
            $goals = (float) ($s['goal_amount'] ?? 0) > 0 ? [[
                'key' => 'g1', 'name' => null, 'amount' => (float) $s['goal_amount'], 'period' => $s['goal_period'] ?? 'month',
                'type' => $s['goal_reward_type'] ?? 'points', 'reward' => (float) ($s['goal_reward'] ?? 0), 'active' => true,
            ]] : [];
        }

        return array_values(array_map(fn ($g) => [
            'key' => (string) $g['key'], 'name' => $g['name'] ?? null, 'amount' => (float) $g['amount'],
            'period' => isset(self::PERIODS[$g['period'] ?? '']) ? $g['period'] : 'month',
            'from' => $g['from'] ?? null, 'to' => $g['to'] ?? null,
            'type' => in_array($g['type'] ?? 'points', self::TYPES, true) ? $g['type'] : 'points', 'reward' => (float) $g['reward'],
            'product_id' => ($g['type'] ?? null) === 'item' && ! empty($g['product_id']) ? (int) $g['product_id'] : null, // صنف المكافأة، وreward = كميته
            'active' => (bool) ($g['active'] ?? true),
            'metric' => isset(self::METRICS[$g['metric'] ?? '']) ? $g['metric'] : 'spend',
            'min' => (float) ($g['min'] ?? 0), // الزيارات: الحد الأدنى للزيارة
            // الزيارات (TAS-3407): زيارة واحدة في اليوم مهما تعددت الفواتير (الافتراضي)، والحد الأدنى بالفاتورة الواحدة أو بمجموع اليوم
            'per_day' => (bool) ($g['per_day'] ?? true),
            'min_basis' => ($g['min_basis'] ?? 'invoice') === 'day' ? 'day' : 'invoice',
            'scope' => in_array($g['scope'] ?? 'all', ['all', 'categories', 'products'], true) ? ($g['scope'] ?? 'all') : 'all', // الأصناف المحسوبة
            'ids' => array_values(array_map('intval', $g['ids'] ?? [])),
        ], $goals));
    }

    /**
     * الأهداف الفعّالة الآن (أو في تاريخ $at): مفعّلة وبمبلغ ومكافأة، والمحددة بفترة داخل فترتها.
     * تعمل بإضافة الولاء ولو كان برنامج النقاط موقوفًا (TAS-3805: بطاقة أختام بلا نقاط)، إلا الهدف الذي مكافأته نقاط.
     */
    public static function active(Establishment $est, ?Carbon $at = null): array
    {
        if (! Addons::on($est, 'loyalty')) {
            return [];
        }
        $points = Loyalty::enabled($est);
        $day = ($at ?? now())->copy()->timezone(self::tz())->toDateString();

        return array_values(array_filter(self::all($est), fn ($g) => $g['active'] && $g['amount'] > 0 && $g['reward'] > 0 && ($g['type'] !== 'item' || $g['product_id']) && ($g['type'] !== 'points' || $points)
            && ($g['period'] !== 'range' || ($g['from'] && $g['to'] && $day >= $g['from'] && $day <= $g['to']))));
    }

    /** للتوافق: هل في هدف فعّال */
    public static function settings(Establishment $est): ?array
    {
        return self::active($est)[0] ?? null;
    }

    private static function tz(): string
    {
        return config('app.display_timezone');
    }

    /** @return array{0:string,1:?Carbon,2:?Carbon} مفتاح الفترة وبدايتها ونهايتها (بتوقيت العرض) */
    public static function period(array|string $goal, ?Carbon $at = null): array
    {
        $g = is_array($goal) ? $goal : ['period' => $goal];
        $at = ($at ?? now())->copy()->timezone(self::tz());

        return match ($g['period']) {
            'year' => [$at->format('Y'), $at->copy()->startOfYear(), $at->copy()->endOfYear()],
            'lifetime' => ['all', null, null],
            'range' => ['r'.str_replace('-', '', (string) $g['from']), Carbon::parse($g['from'], self::tz())->startOfDay(), Carbon::parse($g['to'], self::tz())->endOfDay()],
            default => [$at->format('Y-m'), $at->copy()->startOfMonth(), $at->copy()->endOfMonth()],
        };
    }

    public static function spent(Party $party, array|string $goal, ?Carbon $at = null): float
    {
        [, $from, $to] = self::period($goal, $at);
        $q = fn (string $kind) => (float) Invoice::where('party_id', $party->id)->where('kind', $kind)
            ->when($from, fn ($x) => $x->whereBetween('created_at', [$from->copy()->tz(config('app.timezone')), $to->copy()->tz(config('app.timezone'))]))->sum('total');

        return round(max(0, $q('sale') - $q('credit_note')), 2);
    }

    /** مقدار التقدّم في الفترة: المبلغ، أو عدد الزيارات، أو عدد القطع المشمولة (والمرتجع يُنقص المبلغ والقطع) */
    public static function measure(Party $party, array $g, ?Carbon $at = null): float
    {
        if ($g['metric'] === 'spend') {
            return self::spent($party, $g, $at);
        }
        [, $from, $to] = self::period($g, $at);
        $between = fn ($x, string $col) => $from ? $x->whereBetween($col, [$from->copy()->tz(config('app.timezone')), $to->copy()->tz(config('app.timezone'))]) : $x;
        if ($g['metric'] === 'visits') {
            if (! $g['per_day']) {
                return (float) $between(Invoice::where('party_id', $party->id)->where('kind', 'sale')->where('status', 'issued')
                    ->when($g['min'] > 0, fn ($x) => $x->where('total', '>=', $g['min'] - 0.004)), 'created_at')->count();
            }

            return (float) self::visitDays($party, $g, $between);
        }
        $q = fn (string $kind) => (float) $between(self::scoped(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.party_id', $party->id)->where('invoices.kind', $kind), $g), 'invoices.created_at')
            ->sum(DB::raw('invoice_items.quantity * invoice_items.unit_factor'));

        return max(0, round($q('sale') - $q('credit_note'), 3));
    }

    /**
     * عدد أيام الزيارة (بتوقيت العرض): يوم فيه فاتورة صافيها (بعد مرتجعها) يبلغ الحد، أو مجموع صافي فواتير اليوم يبلغه.
     * المرتجع يُنسب إلى يوم فاتورته الأصلية، فيُلغي الزيارة إن نزل بها تحت الحد. التجميع في PHP ليعمل على MySQL وSQLite.
     */
    private static function visitDays(Party $party, array $g, \Closure $between): int
    {
        return self::dayNets($party, $between)->filter(fn ($nets) => self::isVisit($g, $nets))->count();
    }

    /** صافي كل فاتورة بيع (بعد مرتجعها) مجمّعًا بيوم إصدارها: [يوم => [صافي…]] */
    private static function dayNets(Party $party, \Closure $between)
    {
        $sales = $between(Invoice::where('party_id', $party->id)->where('kind', 'sale')->where('status', 'issued'), 'created_at')
            ->reorder()->get(['id', 'total', 'created_at']);
        $returned = $sales->pluck('id')->chunk(500)->flatMap(fn ($ids) => Invoice::where('kind', 'credit_note')->whereIn('original_invoice_id', $ids->all())
            ->reorder()->get(['original_invoice_id', 'total']))->groupBy('original_invoice_id')->map(fn ($r) => (float) $r->sum('total'));

        return $sales->groupBy(fn (Invoice $i) => $i->created_at->copy()->timezone(self::tz())->toDateString())
            ->map(fn ($rows) => $rows->map(fn (Invoice $i) => round((float) $i->total - ($returned[$i->id] ?? 0), 2)));
    }

    private static function isVisit(array $g, $nets): bool
    {
        $min = $g['min'] > 0 ? $g['min'] - 0.004 : 0.005;

        return $g['min_basis'] === 'day' ? $nets->sum() >= $min : $nets->contains(fn ($n) => $n >= $min);
    }

    /** زيارة اليوم لنقطة البيع: هل حُسبت، وصافي مشتريات اليوم (لأثر الفاتورة الحالية) */
    public static function today(Party $party, array $g): array
    {
        $tz = config('app.timezone');
        $day = now()->timezone(self::tz());
        $nets = self::dayNets($party, fn ($x, string $col) => $x->whereBetween($col, [$day->copy()->startOfDay()->tz($tz), $day->copy()->endOfDay()->tz($tz)]))->first() ?? collect();

        return ['counted' => $nets->isNotEmpty() && self::isVisit($g, $nets), 'net' => round((float) $nets->sum(), 2)];
    }

    /** قطع الفاتورة الواحدة المشمولة بهدف الأصناف */
    public static function invoiceItems(Invoice $invoice, array $g): float
    {
        return round((float) self::scoped(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')->where('invoice_items.invoice_id', $invoice->id), $g)
            ->sum(DB::raw('invoice_items.quantity * invoice_items.unit_factor')), 3);
    }

    private static function scoped($q, array $g)
    {
        return match ($g['scope']) {
            'products' => $q->whereIn('invoice_items.product_id', $g['ids'] ?: [0]),
            'categories' => $q->whereIn('invoice_items.product_id', Product::inCategory($g['ids'] ?: [0])->select('id')),
            default => $q,
        };
    }

    /** وحدة العدّ: ر.س، أو زيارة، أو قطعة */
    public static function unit(array $g, float $n = 2): string
    {
        return match ($g['metric']) {
            'visits' => $n == 1 ? __('زيارة') : __('زيارات'),
            'items' => $n == 1 ? __('قطعة') : __('قطع'),
            default => __('ر.س'),
        };
    }

    public static function amountLabel(array $g, ?float $v = null): string
    {
        $v ??= $g['amount'];

        return ($g['metric'] === 'spend' ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3, '.', ','), '0'), '.')).' '.self::unit($g, $v);
    }

    public static function rewardLabel(array $g): string
    {
        return match ($g['type']) {
            'voucher' => __('قسيمة بقيمة :x ر.س', ['x' => number_format($g['reward'], 2)]),
            'item' => self::itemLabel($g['product_id'], $g['reward']),
            default => __(':x نقطة', ['x' => number_format($g['reward'])]),
        };
    }

    /** «قهوة مختصة مجانًا» أو «2 × قهوة مختصة مجانًا» */
    public static function itemLabel(?int $productId, float $qty): string
    {
        static $names = [];
        $name = $productId ? ($names[$productId] ??= (string) Product::whereKey($productId)->value('name')) : '';
        $q = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');

        return $qty > 1 ? __(':n × :name مجانًا', ['n' => $q, 'name' => $name]) : __(':name مجانًا', ['name' => $name]);
    }

    /** نص بطاقة الزيارات للمحفظة: «3 من 10 · بطاقة القهوة» لأول بطاقة زيارات فعّالة، ومعه المكافآت المعلّقة، وnull = لا بطاقة ولا مكافأة */
    public static function visitsText(Party $party): ?string
    {
        $g = collect(self::progressAll($party))->firstWhere('metric', 'visits');
        $free = collect(self::pendingItems($party))->pluck('label');
        $text = $g ? __(':n من :of', ['n' => (int) $g['into'], 'of' => (int) $g['goal']]).($g['name'] ? ' · '.$g['name'] : '') : null;

        return collect([$text, $free->isNotEmpty() ? '🎁 '.$free->join('، ') : null])->filter()->join(' — ') ?: null;
    }

    /**
     * أول بطاقة أختام فعّالة للعميل لرسم أختامها في بطاقة المحفظة (TAS-3805): الأختام المجمعة في الدورة الحالية وعددها والمكافأة.
     *
     * @return array{have: int, of: int, name: ?string, reward: string}|null
     */
    public static function stampCard(Party $party): ?array
    {
        $g = collect(self::progressAll($party))->first(fn ($g) => $g['stamps'] !== null);

        // free: قسائم «صنف مجاني» المعلّقة للعميل، تظهر في حقل «قسائم مجانية» بدل خانة الهدية (طلب حسن BUG-5124)
        return $g ? ['have' => (int) floor($g['into'] + 1e-9), 'of' => (int) $g['stamps'], 'name' => $g['name'], 'reward' => $g['reward'],
            'free' => CustomerGoalReward::where('party_id', $party->id)->where('reward_type', 'item')->whereNull('redeemed_invoice_id')->whereNull('cancelled_at')->count()] : null;
    }

    /** مكافآت «صنف مجاني» المعلّقة للعميل (لم تُستبدل ولم تُلغَ)، لنقطة البيع وبطاقته */
    public static function pendingItems(Party $party): array
    {
        return CustomerGoalReward::with('product:id,name,name_en')->where('party_id', $party->id)->where('reward_type', 'item')
            ->whereNull('redeemed_invoice_id')->whereNull('cancelled_at')->whereNotNull('product_id')->orderBy('id')->get()
            ->map(fn ($r) => ['id' => $r->id, 'product_id' => $r->product_id, 'name' => $r->product?->name, 'quantity' => (float) $r->quantity,
                'label' => self::itemLabel($r->product_id, (float) $r->quantity)])->values()->all();
    }

    /**
     * سطور الاستبدال في البيع (items[].goal_reward_id): المكافأة للعميل نفسه ومعلّقة وللصنف نفسه وبكمية لا تتجاوزها،
     * فيصير السطر مجانيًا (سعر يدوي صفر بلا خصم). تُقفل المكافآت هنا وتُعلَّم مستبدلة بعد إنشاء الفاتورة (redeem).
     */
    public static function claim(?Party $party, array $items): array
    {
        $ids = array_values(array_filter(array_map(fn ($i) => (int) ($i['goal_reward_id'] ?? 0), $items)));
        if (! $ids) {
            return $items;
        }
        if (! $party || count($ids) !== count(array_unique($ids))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('مكافأة الصنف المجاني غير صالحة لهذا العميل.')]);
        }
        $rewards = CustomerGoalReward::whereIn('id', $ids)->where('party_id', $party->id)->where('reward_type', 'item')
            ->whereNull('redeemed_invoice_id')->whereNull('cancelled_at')->lockForUpdate()->get()->keyBy('id');
        foreach ($items as $k => $i) {
            if (empty($i['goal_reward_id'])) {
                continue;
            }
            $r = $rewards[(int) $i['goal_reward_id']] ?? null;
            if (! $r || (int) $r->product_id !== (int) $i['product_id'] || (float) $i['quantity'] - (float) $r->quantity > 0.0005 || ! empty($i['unit_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('مكافأة الصنف المجاني غير صالحة لهذا العميل أو استُبدلت من قبل.')]);
            }
            $items[$k] = ['price' => 0, 'discount' => 0, 'goal_reward_id' => $r->id] + array_diff_key($i, array_flip(['price', 'discount', 'price_list_id', 'locked_promotion']));
        }

        return $items;
    }

    /** يعلّم مكافآت الصنف المجاني مستبدلة بسطور الفاتورة (داخل معاملتها) */
    public static function redeem(Invoice $invoice): void
    {
        $ids = $invoice->items()->whereNotNull('customer_goal_reward_id')->pluck('customer_goal_reward_id');
        if ($ids->isNotEmpty()) {
            $done = CustomerGoalReward::whereIn('id', $ids)->whereNull('redeemed_invoice_id')->whereNull('cancelled_at')->update(['redeemed_invoice_id' => $invoice->id, 'redeemed_at' => now()]);
            if ($done !== $ids->count()) { // استُبدلت من جهاز آخر في اللحظة نفسها: تُلغى الفاتورة كلها
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('مكافأة الصنف المجاني غير صالحة لهذا العميل أو استُبدلت من قبل.')]);
            }
        }
    }

    /** وصف الهدف: الاسم أو «1,000 ر.س شهريًا»، والفترة المحددة بتاريخيها */
    public static function label(array $g): string
    {
        $period = $g['period'] === 'range' ? __('من :from إلى :to', ['from' => $g['from'], 'to' => $g['to']]) : __(self::PERIODS[$g['period']]);

        return ($g['name'] ? $g['name'].' · ' : '').self::amountLabel($g).' '.$period;
    }

    /** تقدّم العميل نحو كل هدف فعّال */
    public static function progressAll(Party $party, ?Establishment $est = null): array
    {
        $est ??= $party->establishment;
        if (! $est || ! $party->is_customer) {
            return [];
        }

        return array_map(function ($g) use ($party) {
            // هدف الفاتورة الواحدة: كل فاتورة تبدأ من صفر
            $spent = $g['period'] === 'invoice' ? 0.0 : self::measure($party, $g);
            [$key] = $g['period'] === 'invoice' ? [null] : self::period($g);
            $done = (int) floor($spent / $g['amount'] + 1e-9);
            $into = round($spent - $done * $g['amount'], 2);

            return [
                'key' => $g['key'], 'label' => self::label($g), 'name' => $g['name'],
                'goal' => $g['amount'], 'period' => $g['period'], 'period_label' => $g['period'] === 'range' ? __('حتى :to', ['to' => $g['to']]) : __(self::PERIODS[$g['period']]),
                'spent' => $spent, 'into' => $into, 'remaining' => round($g['amount'] - $into, 2), 'pct' => (int) floor($into / $g['amount'] * 100),
                'reached' => $done, 'rewarded' => $key ? CustomerGoalReward::where('party_id', $party->id)->where('goal_key', $g['key'])->where('period_key', $key)->count() : 0,
                'reward' => self::rewardLabel($g),
                // نقطة البيع تحسب أثر الفاتورة الحالية بنفس القاعدة
                'metric' => $g['metric'], 'min' => $g['min'], 'scope' => $g['scope'], 'ids' => $g['ids'], 'unit' => self::unit($g),
                'stamps' => $g['metric'] !== 'spend' && $g['amount'] <= 30 ? (int) $g['amount'] : null,
            ] + ($g['metric'] === 'visits' ? ['per_day' => $g['per_day'], 'min_basis' => $g['min_basis']] + ($g['per_day'] ? ['today' => self::today($party, $g)] : []) : []);
        }, self::active($est));
    }

    /** أقرب هدف للعميل (الأقل باقيًا) لنقطة البيع وشاشة العميل */
    public static function progress(Party $party, ?Establishment $est = null): ?array
    {
        $all = self::progressAll($party, $est);

        return $all ? collect($all)->sortByDesc(fn ($g) => $g['period'] === 'invoice' ? -1 : $g['pct'])->first() : null;
    }

    /** بعد إصدار فاتورة البيع: يكافئ كل هدف اكتمل ولم يُكافأ بعد */
    public function check(Invoice $invoice, User $user): array
    {
        if ($invoice->kind !== 'sale' || ! $invoice->party_id) {
            return [];
        }
        $est = Establishment::find($invoice->establishment_id);
        $goals = self::active($est, $invoice->created_at);
        $party = $goals ? Party::lockForUpdate()->find($invoice->party_id) : null;
        if (! $party?->is_customer) {
            return [];
        }
        $out = [];
        foreach ($goals as $g) {
            if ($g['period'] === 'invoice') {
                // الفاتورة الواحدة تبلغ المبلغ: مكافأة واحدة لها
                $value = match ($g['metric']) {
                    'items' => self::invoiceItems($invoice, $g), 'visits' => 0.0, default => (float) $invoice->total
                };
                [$key, $reached] = ['i'.$invoice->id, $value + 0.004 >= $g['amount'] ? 1 : 0];
            } else {
                [$key] = self::period($g, $invoice->created_at);
                $reached = (int) floor(self::measure($party, $g, $invoice->created_at) / $g['amount'] + 1e-9);
            }
            $rewarded = CustomerGoalReward::where('party_id', $party->id)->where('goal_key', $g['key'])->where('period_key', $key)->max('cycle') ?? 0;
            for ($c = $rewarded + 1; $c <= min($reached, $rewarded + self::MAX_PER_INVOICE); $c++) {
                $out[] = $this->reward($est, $party, $g, $key, $c, $invoice, $user);
            }
        }

        return $out;
    }

    private function reward(Establishment $est, Party $party, array $g, string $key, int $cycle, Invoice $invoice, User $user): array
    {
        $note = ($g['metric'] === 'spend' ? 'مكافأة هدف الشراء ' : 'مكافأة بطاقة الأختام ').($g['name'] ? $g['name'].' ' : '').self::amountLabel($g).' ('.$key.' #'.$cycle.')';
        $row = ['establishment_id' => $est->id, 'party_id' => $party->id, 'goal_key' => $g['key'], 'period_key' => $key, 'cycle' => $cycle, 'goal_amount' => $g['amount'],
            'reward_type' => $g['type'], 'invoice_id' => $invoice->id];
        if ($g['type'] === 'voucher') {
            $card = app(GiftCardService::class)->issuePromo($est, $invoice->branch_id, ['amount' => $g['reward'], 'party_id' => $party->id, 'note' => $note,
                'message' => $g['metric'] === 'spend' ? __('مبروك! بلغت هدف الشراء :goal ر.س، وهذه قسيمتك.', ['goal' => number_format($g['amount'], 0)])
                    : __('مبروك! اكتملت بطاقة أختامك (:goal)، وهذه هديتك.', ['goal' => self::amountLabel($g)])], $user)->first();
            CustomerGoalReward::create($row + ['amount' => $g['reward'], 'gift_card_id' => $card->id]);

            return ['type' => 'voucher', 'amount' => $g['reward'], 'code' => $card->code, 'url' => StoreDomain::route('gift-cards.public', $card->public_token)];
        }
        if ($g['type'] === 'item') {
            CustomerGoalReward::create($row + ['product_id' => $g['product_id'], 'quantity' => $g['reward']]);

            return ['type' => 'item', 'product_id' => $g['product_id'], 'quantity' => $g['reward'], 'label' => self::itemLabel($g['product_id'], $g['reward'])];
        }
        app(Loyalty::class)->goalPoints($party, (int) $g['reward'], $note, $user);
        CustomerGoalReward::create($row + ['points' => (int) $g['reward']]);

        return ['type' => 'points', 'points' => (int) $g['reward']];
    }
}
