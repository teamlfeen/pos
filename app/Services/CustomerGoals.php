<?php

namespace App\Services;

use App\Models\CustomerGoalReward;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * هدف الشراء (ضمن برنامج الولاء): كلما بلغت مشتريات العميل مبلغ الهدف في الفترة (شهر/سنة/تراكمي)
 * يُكافأ مرة واحدة لكل هدف مكتمل: نقاط ولاء (مصروف ولاء ↔ التزام النقاط) أو قسيمة شرائية (مصروف تسويق ↔ التزام البطاقات).
 * المشتريات = فواتير البيع ناقص إشعارات المرتجع في الفترة.
 */
class CustomerGoals
{
    public const PERIODS = ['month' => 'شهريًا', 'year' => 'سنويًا', 'lifetime' => 'تراكمي'];

    public const MAX_PER_INVOICE = 10;

    /** الإعداد الفعّال أو null إن كان الهدف موقوفًا */
    public static function settings(Establishment $est): ?array
    {
        if (! Loyalty::enabled($est)) {
            return null;
        }
        $s = Loyalty::settings($est);
        $goal = (float) ($s['goal_amount'] ?? 0);
        $reward = (float) ($s['goal_reward'] ?? 0);
        if ($goal <= 0 || $reward <= 0) {
            return null;
        }

        return ['amount' => $goal, 'period' => $s['goal_period'] ?? 'month', 'type' => ($s['goal_reward_type'] ?? 'points') === 'voucher' ? 'voucher' : 'points', 'reward' => $reward];
    }

    private static function tz(): string
    {
        return config('app.display_timezone');
    }

    /** @return array{0:string,1:?Carbon,2:?Carbon} مفتاح الفترة وبدايتها ونهايتها (بتوقيت العرض) */
    public static function period(string $period, ?Carbon $at = null): array
    {
        $at = ($at ?? now())->copy()->timezone(self::tz());

        return match ($period) {
            'year' => [$at->format('Y'), $at->copy()->startOfYear(), $at->copy()->endOfYear()],
            'lifetime' => ['all', null, null],
            default => [$at->format('Y-m'), $at->copy()->startOfMonth(), $at->copy()->endOfMonth()],
        };
    }

    public static function spent(Party $party, string $period, ?Carbon $at = null): float
    {
        [, $from, $to] = self::period($period, $at);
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

    /** تقدّم العميل نحو الهدف الحالي (للشاشات) */
    public static function progress(Party $party, ?Establishment $est = null): ?array
    {
        $est ??= $party->establishment;
        $g = $est ? self::settings($est) : null;
        if (! $g || ! $party->is_customer) {
            return null;
        }
        $spent = self::spent($party, $g['period']);
        [$key] = self::period($g['period']);
        $done = (int) floor($spent / $g['amount'] + 1e-9);
        $into = round($spent - $done * $g['amount'], 2);

        return [
            'goal' => $g['amount'], 'period' => $g['period'], 'period_label' => __(self::PERIODS[$g['period']]),
            'spent' => $spent, 'into' => $into, 'remaining' => round($g['amount'] - $into, 2), 'pct' => (int) floor($into / $g['amount'] * 100),
            'reached' => $done, 'rewarded' => CustomerGoalReward::where('party_id', $party->id)->where('period_key', $key)->count(),
            'reward' => self::rewardLabel($g),
        ];
    }

    /** بعد إصدار فاتورة البيع: يكافئ كل هدف اكتمل ولم يُكافأ بعد في هذه الفترة */
    public function check(Invoice $invoice, User $user): array
    {
        if ($invoice->kind !== 'sale' || ! $invoice->party_id) {
            return [];
        }
        $est = Establishment::find($invoice->establishment_id);
        $g = self::settings($est);
        $party = Party::lockForUpdate()->find($invoice->party_id);
        if (! $g || ! $party?->is_customer) {
            return [];
        }
        [$key] = self::period($g['period'], $invoice->created_at);
        $reached = (int) floor(self::spent($party, $g['period'], $invoice->created_at) / $g['amount'] + 1e-9);
        $rewarded = CustomerGoalReward::where('party_id', $party->id)->where('period_key', $key)->max('cycle') ?? 0;
        $out = [];
        for ($c = $rewarded + 1; $c <= min($reached, $rewarded + self::MAX_PER_INVOICE); $c++) {
            $note = 'مكافأة هدف الشراء '.number_format($g['amount'], 0).' ('.$key.' #'.$c.')';
            $row = ['establishment_id' => $est->id, 'party_id' => $party->id, 'period_key' => $key, 'cycle' => $c, 'goal_amount' => $g['amount'],
                'reward_type' => $g['type'], 'invoice_id' => $invoice->id];
            if ($g['type'] === 'voucher') {
                $card = app(GiftCardService::class)->issuePromo($est, $invoice->branch_id, ['amount' => $g['reward'], 'party_id' => $party->id, 'note' => $note,
                    'message' => __('مبروك! بلغت هدف الشراء :goal ر.س، وهذه قسيمتك.', ['goal' => number_format($g['amount'], 0)])], $user)->first();
                $row += ['amount' => $g['reward'], 'gift_card_id' => $card->id];
                $out[] = ['type' => 'voucher', 'amount' => $g['reward'], 'code' => $card->code, 'url' => route('gift-cards.public', $card->public_token)];
            } else {
                app(Loyalty::class)->goalPoints($party, (int) $g['reward'], $note, $user);
                $row += ['points' => (int) $g['reward']];
                $out[] = ['type' => 'points', 'points' => (int) $g['reward']];
            }
            CustomerGoalReward::create($row);
        }

        return $out;
    }
}
