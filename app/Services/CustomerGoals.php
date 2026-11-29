<?php

namespace App\Services;

use App\Models\CustomerGoalReward;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * أهداف الشراء (ضمن برنامج الولاء): أكثر من هدف، لكلٍّ مبلغه وفترته ومكافأته.
 * الفترة: شهري/سنوي/تراكمي (كلما بلغت المشتريات المبلغ يُكافأ مرة)، أو فترة محددة بتاريخين، أو على الفاتورة الواحدة (فاتورة تبلغ المبلغ تُكافأ مرة).
 * المكافأة: نقاط ولاء (مصروف ولاء ↔ التزام النقاط) أو قسيمة شرائية (مصروف تسويق ↔ التزام البطاقات).
 * المشتريات = فواتير البيع ناقص إشعارات المرتجع في الفترة.
 */
class CustomerGoals
{
    public const PERIODS = ['month' => 'شهريًا', 'year' => 'سنويًا', 'lifetime' => 'تراكمي', 'range' => 'فترة محددة', 'invoice' => 'على الفاتورة الواحدة'];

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
            ->when($from, fn ($x) => $x->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()]))->sum('total');

        return round(max(0, $q('sale') - $q('credit_note')), 2);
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

        return ($g['name'] ? $g['name'].' · ' : '').number_format($g['amount'], 0).' '.__('ر.س').' '.$period;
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
            $spent = $g['period'] === 'invoice' ? 0.0 : self::spent($party, $g);
            [$key] = $g['period'] === 'invoice' ? [null] : self::period($g);
            $done = (int) floor($spent / $g['amount'] + 1e-9);
            $into = round($spent - $done * $g['amount'], 2);

            return [
                'key' => $g['key'], 'label' => self::label($g), 'name' => $g['name'],
                'goal' => $g['amount'], 'period' => $g['period'], 'period_label' => $g['period'] === 'range' ? __('حتى :to', ['to' => $g['to']]) : __(self::PERIODS[$g['period']]),
                'spent' => $spent, 'into' => $into, 'remaining' => round($g['amount'] - $into, 2), 'pct' => (int) floor($into / $g['amount'] * 100),
                'reached' => $done, 'rewarded' => $key ? CustomerGoalReward::where('party_id', $party->id)->where('goal_key', $g['key'])->where('period_key', $key)->count() : 0,
                'reward' => self::rewardLabel($g),
            ];
        }, self::active($est));
    }

    /** أقرب هدف للعميل (الأقل باقيًا) لنقطة البيع وشاشة العميل */
    public static function progress(Party $party, ?Establishment $est = null): ?array
    {
        $all = self::progressAll($party, $est);

        return $all ? collect($all)->sortBy('remaining')->first() : null;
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
                [$key, $reached] = ['i'.$invoice->id, (float) $invoice->total + 0.004 >= $g['amount'] ? 1 : 0];
            } else {
                [$key] = self::period($g, $invoice->created_at);
                $reached = (int) floor(self::spent($party, $g, $invoice->created_at) / $g['amount'] + 1e-9);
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
        $note = 'مكافأة هدف الشراء '.($g['name'] ? $g['name'].' ' : '').number_format($g['amount'], 0).' ('.$key.' #'.$cycle.')';
        $row = ['establishment_id' => $est->id, 'party_id' => $party->id, 'goal_key' => $g['key'], 'period_key' => $key, 'cycle' => $cycle, 'goal_amount' => $g['amount'],
            'reward_type' => $g['type'], 'invoice_id' => $invoice->id];
        if ($g['type'] === 'voucher') {
            $card = app(GiftCardService::class)->issuePromo($est, $invoice->branch_id, ['amount' => $g['reward'], 'party_id' => $party->id, 'note' => $note,
                'message' => __('مبروك! بلغت هدف الشراء :goal ر.س، وهذه قسيمتك.', ['goal' => number_format($g['amount'], 0)])], $user)->first();
            CustomerGoalReward::create($row + ['amount' => $g['reward'], 'gift_card_id' => $card->id]);

            return ['type' => 'voucher', 'amount' => $g['reward'], 'code' => $card->code, 'url' => route('gift-cards.public', $card->public_token)];
        }
        app(Loyalty::class)->goalPoints($party, (int) $g['reward'], $note, $user);
        CustomerGoalReward::create($row + ['points' => (int) $g['reward']]);

        return ['type' => 'points', 'points' => (int) $g['reward']];
    }
}
