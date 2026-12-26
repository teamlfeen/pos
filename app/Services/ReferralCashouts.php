<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\PointCashout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحويل نقاط الإحالة إلى مال (متابعة TAS-2974، طلب حسن #147).
 * - المتاح: صافي ما كسبه العميل من الإحالة ناقص ما حوّله أو طلبه، ولا يتجاوز رصيد نقاطه بعد الطلبات المعلّقة.
 *   نقاط الشراء العادية لا تتحول إلى مال.
 * - رصيد شراء (credit): فوري، بطاقة رصيد باسم العميل تُستخدم عند الكاشير.
 * - سحب نقدي (cash): طلب واحد معلّق للعميل، تُخصم نقاطه عند دفع التاجر من الصندوق (نقدًا أو تحويلًا).
 * القيد: حركة النقاط تعكس مصروف الولاء بقيمتها في الالتزام، والبطاقة أو حركة الصندوق تقيّد المبلغ على مصروف الولاء.
 */
class ReferralCashouts
{
    public function __construct(
        private readonly Loyalty $loyalty,
        private readonly GiftCardService $cards,
        private readonly PaymentRecorder $payments,
    ) {}

    public static function on(?Establishment $est): bool
    {
        return Referrals::on($est) && Referrals::settings($est)['cashout'];
    }

    /** الطرق المتاحة للعميل حسب إعداد التاجر @return list<string> */
    public static function kinds(Establishment $est): array
    {
        return match (Referrals::settings($est)['cashout_to']) {
            'credit' => ['credit'],
            'cash' => ['cash'],
            default => ['credit', 'cash'],
        };
    }

    /** ريال لكل نقطة عند التحويل */
    public static function unit(Establishment $est): float
    {
        $v = Referrals::settings($est)['cashout_value'];

        return $v > 0 ? $v : Loyalty::settings($est)['point_value'];
    }

    public static function amountFor(Establishment $est, int $points): float
    {
        return round($points * self::unit($est), 2);
    }

    /** النقاط القابلة للتحويل الآن */
    public static function available(Party $party): int
    {
        $earned = (int) LoyaltyTransaction::where('party_id', $party->id)->whereIn('type', ['referral', 'referral_reverse'])->sum('points');
        $used = (int) PointCashout::where('party_id', $party->id)->whereIn('status', ['pending', 'paid'])->sum('points');
        $pending = (int) PointCashout::where('party_id', $party->id)->where('status', 'pending')->sum('points');

        return max(0, min($earned - $used, (int) $party->loyalty_points - $pending));
    }

    /** ملخص للعميل في حسابه بالمتجر (أو null حين لا تتاح الميزة) */
    public static function summary(Party $party): ?array
    {
        $est = Establishment::find($party->establishment_id);
        if (! self::on($est)) {
            return null;
        }
        $points = self::available($party);
        $s = Referrals::settings($est);

        return [
            'points' => $points,
            'amount' => self::amountFor($est, $points),
            'unit' => self::unit($est),
            'min' => $s['cashout_min'],
            'kinds' => self::kinds($est),
            'pending' => PointCashout::where('party_id', $party->id)->where('status', 'pending')->first(),
            'history' => PointCashout::where('party_id', $party->id)->with('giftCard:id,public_token,code,balance,status')->latest('id')->limit(5)->get(),
        ];
    }

    /**
     * طلب العميل (أو التاجر نيابة عنه).
     *
     * @param  array{kind: string, points: int, iban?: ?string, holder?: ?string, note?: ?string}  $d
     */
    public function request(Party $party, array $d, ?User $user = null): PointCashout
    {
        $est = Establishment::find($party->establishment_id);
        if (! self::on($est)) {
            throw ValidationException::withMessages(['points' => __('تحويل النقاط غير متاح في هذا المتجر.')]);
        }
        $kind = $d['kind'];
        if (! in_array($kind, self::kinds($est), true)) {
            throw ValidationException::withMessages(['kind' => __('طريقة التحويل هذه غير متاحة.')]);
        }

        return DB::transaction(function () use ($party, $d, $user, $est, $kind) {
            $party = Party::lockForUpdate()->find($party->id);
            $points = (int) $d['points'];
            $min = Referrals::settings($est)['cashout_min'];
            $available = self::available($party);
            if ($points < $min) {
                throw ValidationException::withMessages(['points' => __('أقل عدد للتحويل :n نقطة.', ['n' => number_format($min)])]);
            }
            if ($points > $available) {
                throw ValidationException::withMessages(['points' => __('المتاح للتحويل :n نقطة فقط.', ['n' => number_format($available)])]);
            }
            if ($kind === 'cash' && PointCashout::where('party_id', $party->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['points' => __('لديك طلب سحب بانتظار الاعتماد. انتظر قرار المتجر أو ألغِ الطلب.')]);
            }
            $iban = $kind === 'cash' && ! empty($d['iban']) ? strtoupper(preg_replace('/\s+/', '', $d['iban'])) : null;
            $cashout = PointCashout::create([
                'establishment_id' => $party->establishment_id, 'party_id' => $party->id, 'kind' => $kind, 'status' => 'pending',
                'points' => $points, 'unit' => self::unit($est), 'amount' => self::amountFor($est, $points),
                'iban' => $iban, 'holder' => $iban ? ($d['holder'] ?? null) ?: $party->name : null, 'note' => $d['note'] ?? null,
            ]);
            if ($kind === 'credit') {
                // رصيد الشراء فوري: النقاط تُخصم والبطاقة تصدر في المعاملة نفسها
                $tx = $this->loyalty->cashout($party, $points, $user, 'رصيد شراء من نقاط الإحالة');
                $card = $this->cards->issueFromPoints($est, $party, (float) $cashout->amount, $user, 'رصيد شراء من '.number_format($points).' نقطة إحالة');
                $cashout->update(['status' => 'paid', 'loyalty_transaction_id' => $tx->id, 'gift_card_id' => $card->id, 'decided_by' => $user?->id, 'decided_at' => now()]);
            }

            return $cashout;
        });
    }

    /**
     * دفع طلب السحب من صندوق (نقدًا أو تحويلًا بنكيًا): تُخصم النقاط وتُسجّل حركة الصندوق.
     *
     * @param  array{method: string, financial_account_id?: ?int, reference?: ?string}  $pay
     */
    public function pay(PointCashout $cashout, CashRegister $register, array $pay, User $user): PointCashout
    {
        return DB::transaction(function () use ($cashout, $register, $pay, $user) {
            $cashout = PointCashout::lockForUpdate()->findOrFail($cashout->id);
            if ($cashout->status !== 'pending' || $cashout->kind !== 'cash') {
                throw ValidationException::withMessages(['cashout' => __('هذا الطلب لم يعد بانتظار الاعتماد.')]);
            }
            $party = Party::lockForUpdate()->find($cashout->party_id);
            if ($party->loyalty_points < $cashout->points) {
                throw ValidationException::withMessages(['cashout' => __('رصيد العميل الآن :n نقطة، أقل من الطلب. ارفض الطلب ليطلب من جديد.', ['n' => number_format($party->loyalty_points)])]);
            }
            $tx = $this->loyalty->cashout($party, $cashout->points, $user, 'سحب نقدي لنقاط الإحالة');
            $movement = $this->payments->record($register, 'out', ['amount' => (float) $cashout->amount] + $pay, 'loyalty_cashout', $user, $cashout, $party->id,
                'صرف '.number_format($cashout->points).' نقطة إحالة — '.$party->name);
            $cashout->update(['status' => 'paid', 'loyalty_transaction_id' => $tx->id, 'cash_movement_id' => $movement->id, 'decided_by' => $user->id, 'decided_at' => now()]);

            return $cashout;
        });
    }

    public function reject(PointCashout $cashout, string $reason, User $user): PointCashout
    {
        return $this->close($cashout, 'rejected', $user, $reason);
    }

    /** إلغاء العميل لطلبه المعلّق */
    public function cancel(PointCashout $cashout): PointCashout
    {
        return $this->close($cashout, 'cancelled', null, null);
    }

    private function close(PointCashout $cashout, string $status, ?User $user, ?string $reason): PointCashout
    {
        return DB::transaction(function () use ($cashout, $status, $user, $reason) {
            $cashout = PointCashout::lockForUpdate()->findOrFail($cashout->id);
            if ($cashout->status !== 'pending') {
                throw ValidationException::withMessages(['cashout' => __('هذا الطلب لم يعد بانتظار الاعتماد.')]);
            }
            $cashout->update(['status' => $status, 'reject_reason' => $reason, 'decided_by' => $user?->id, 'decided_at' => now()]);

            return $cashout;
        });
    }

    /** أرقام صفحة الولاء */
    public static function totals(int $estId): array
    {
        $paid = PointCashout::where('establishment_id', $estId)->where('status', 'paid');

        return [
            'pending' => PointCashout::where('establishment_id', $estId)->where('status', 'pending')->count(),
            'credit' => round((float) (clone $paid)->where('kind', 'credit')->sum('amount'), 2),
            'cash' => round((float) (clone $paid)->where('kind', 'cash')->sum('amount'), 2),
        ];
    }
}
