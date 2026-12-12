<?php

namespace App\Services;

use App\Models\CustomerGoalReward;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\StoreDomain;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * أهداف الشراء (ضمن برنامج الولاء): أكثر من هدف، لكلٍّ مبلغه وفترته ومكافأته.
 * الفترة: شهري/سنوي/تراكمي (كلما بلغت المشتريات المبلغ يُكافأ مرة)، أو فترة محددة بتاريخين، أو على الفاتورة الواحدة (فاتورة تبلغ المبلغ تُكافأ مرة).
 * المكافأة: نقاط ولاء (مصروف ولاء ↔ التزام النقاط) أو قسيمة شرائية (مصروف تسويق ↔ التزام البطاقات).
 * المشتريات = فواتير البيع ناقص إشعارات المرتجع في الفترة.
 */
class CustomerGoals
{
    public const PERIODS = ['month' => 'شهريًا', 'year' => 'سنويًا', 'lifetime' => 'تراكمي', 'range' => 'فترة محددة', 'invoice' => 'على الفاتورة الواحدة'];

    /** ما يُعدّ نحو الهدف: مبلغ المشتريات، أو بطاقة أختام بالزيارات (فاتورة = ختم)، أو بالأصناف (قطعة = ختم) */
    public const METRICS = ['spend' => 'مبلغ المشتريات', 'visits' => 'بطاقة أختام: الزيارات', 'items' => 'بطاقة أختام: الأصناف'];

    public const MAX_PER_INVOICE = 10;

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
            'type' => ($g['type'] ?? 'points') === 'voucher' ? 'voucher' : 'points', 'reward' => (float) $g['reward'],
            'active' => (bool) ($g['active'] ?? true),
            'metric' => isset(self::METRICS[$g['metric'] ?? '']) ? $g['metric'] : 'spend',
            'min' => (float) ($g['min'] ?? 0), // الزيارات: أقل قيمة فاتورة تُحسب ختمًا
            'scope' => in_array($g['scope'] ?? 'all', ['all', 'categories', 'products'], true) ? ($g['scope'] ?? 'all') : 'all', // الأصناف المحسوبة
            'ids' => array_values(array_map('intval', $g['ids'] ?? [])),
        ], $goals));
    }

    /** الأهداف الفعّالة الآن (أو في تاريخ $at): مفعّلة وبمبلغ ومكافأة، والمحددة بفترة داخل فترتها */
    public static function active(Establishment $est, ?Carbon $at = null): array
    {
        if (! Loyalty::enabled($est)) {
            return [];
        }
        $day = ($at ?? now())->copy()->timezone(self::tz())->toDateString();

        return array_values(array_filter(self::all($est), fn ($g) => $g['active'] && $g['amount'] > 0 && $g['reward'] > 0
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
            return (float) $between(Invoice::where('party_id', $party->id)->where('kind', 'sale')->where('status', 'issued')
                ->when($g['min'] > 0, fn ($x) => $x->where('total', '>=', $g['min'] - 0.004)), 'created_at')->count();
        }
        $q = fn (string $kind) => (float) $between(self::scoped(InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.party_id', $party->id)->where('invoices.kind', $kind), $g), 'invoices.created_at')
            ->sum(DB::raw('invoice_items.quantity * invoice_items.unit_factor'));

        return max(0, round($q('sale') - $q('credit_note'), 3));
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
            'categories' => $q->whereIn('invoice_items.product_id', Product::whereIn('category_id', DB::table('category_closure')->select('descendant_id')->whereIn('ancestor_id', $g['ids'] ?: [0]))->select('id')),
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
        return $g['type'] === 'voucher'
            ? __('قسيمة بقيمة :x ر.س', ['x' => number_format($g['reward'], 2)])
            : __(':x نقطة', ['x' => number_format($g['reward'])]);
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
            ];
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
        app(Loyalty::class)->goalPoints($party, (int) $g['reward'], $note, $user);
        CustomerGoalReward::create($row + ['points' => (int) $g['reward']]);

        return ['type' => 'points', 'points' => (int) $g['reward']];
    }
}
