<?php

namespace App\Platform;

use App\Accounting\Ledger;
use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\ServiceWallet;
use App\Models\ServiceWalletEntry;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Notifications\ServiceBalanceLow;
use App\Services\StorePayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * رصيد الخدمات للمنشأة (TAS-3762): منفصل عن «محفظة المدفوعات» (مستحقات المبيعات). يُشحن بالبطاقة أو Apple Pay، أو بالتحويل من محفظة المدفوعات،
 * أو تسجله المنصة (تحويل بنكي أو تعديل بسبب). ويُدفع منه الاشتراك والإضافات والرسائل والخدمات وبوالص الشحن عبر لفين.
 * ترتيب مصادر الخصم: رصيد الخدمات، ثم محفظة المدفوعات (إن سمح المالك)، ثم البطاقة المحفوظة في التجديد التلقائي (App\Payments\Billing).
 * كل حركة بقفل صف المحفظة فلا يتجاوز الرصيد خصمان معًا، وتُرحَّل قيدًا في دفاتر المنشأة (Ledger::serviceWallet).
 */
class ServiceBalance
{
    /** محفظة المنشأة (تنشأ أول مرة) */
    public static function wallet(Establishment|int $est, bool $lock = false): ServiceWallet
    {
        $id = self::id($est);
        ServiceWallet::query()->firstOrCreate(['establishment_id' => $id]);

        return ServiceWallet::query()->where('establishment_id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public static function balance(Establishment|int $est): float
    {
        return (float) (ServiceWallet::query()->where('establishment_id', self::id($est))->value('balance') ?? 0);
    }

    /** المتاح للتحويل من محفظة المدفوعات الآن */
    public static function storeAvailable(Establishment|int $est): float
    {
        return max(0.0, StorePayments::balances(self::id($est))['available']);
    }

    /** ما يمكن دفعه الآن دون بطاقة: الرصيد، ومعه متاح محفظة المدفوعات إن سمح المالك */
    public static function spendable(Establishment|int $est): float
    {
        $w = self::wallet($est);

        return round((float) $w->balance + ($w->use_store_wallet ? self::storeAvailable($est) : 0), 2);
    }

    /** «ادفع من الرصيد» متاح للمنشأة: يُعرض في نوافذ الدفع ولو لم تتوفر البطاقة */
    public static function canSpend(Establishment|int|null $est): bool
    {
        return $est !== null && self::spendable($est) > 0;
    }

    /**
     * حركة على الرصيد مع سجلها وقيدها. الخصم (amount سالب) يُرفض إن لم يكفِ الرصيد، إلا force (تعديل المنصة أو تكلفة شحنة مستحقة).
     *
     * @param  array{source?: ?string, online_payment_id?: ?int, online_order_id?: ?int, refund_of_id?: ?int, reference?: ?string, note?: ?string, user_id?: ?int, by_name?: ?string}  $attrs
     *
     * @throws InsufficientBalance
     */
    public static function move(Establishment|int $est, string $type, float $amount, array $attrs = [], bool $force = false): ServiceWalletEntry
    {
        $id = self::id($est);
        $amount = round($amount, 2);

        return DB::transaction(function () use ($id, $type, $amount, $attrs, $force) {
            $w = self::wallet($id, true);
            $after = round((float) $w->balance + $amount, 2);
            if ($amount < 0 && $after < -0.004 && ! $force) {
                throw new InsufficientBalance((float) $w->balance, -$amount);
            }
            $w->forceFill(['balance' => $after] + ($amount > 0 && $after >= (float) $w->low_alert ? ['low_notified_at' => null] : []))->save();
            $entry = ServiceWalletEntry::create([
                'establishment_id' => $id, 'type' => $type, 'amount' => $amount, 'balance_after' => $after, 'created_at' => now(),
                'note' => isset($attrs['note']) ? Str::limit((string) $attrs['note'], 250, '') : null,
            ] + array_intersect_key($attrs, array_flip(['source', 'online_payment_id', 'online_order_id', 'refund_of_id', 'reference', 'user_id', 'by_name'])));
            Ledger::queue($entry);

            return $entry;
        });
    }

    /**
     * يدفع مبلغًا من الرصيد، ويكمل النقص بتحويل من محفظة المدفوعات إن سمح المالك. يرمي InsufficientBalance إن لم يكفِ المصدران.
     *
     * @throws InsufficientBalance
     */
    public static function spend(Establishment|int $est, string $type, float $amount, array $attrs = []): ServiceWalletEntry
    {
        $id = self::id($est);
        $amount = round($amount, 2);

        return DB::transaction(function () use ($id, $type, $amount, $attrs) {
            $w = self::wallet($id, true);
            $short = round($amount - (float) $w->balance, 2);
            if ($short > 0.004) {
                $store = $w->use_store_wallet ? self::storeAvailable($id) : 0.0;
                if ($store + 0.004 < $short) {
                    throw new InsufficientBalance((float) $w->balance + $store, $amount);
                }
                self::fromStore($id, $short, $attrs['user_id'] ?? null, __('لإكمال دفع :what', ['what' => __(ServiceWalletEntry::TYPES[$type] ?? $type)]));
            }

            return self::move($id, $type, -$amount, $attrs);
        });
    }

    /**
     * تحويل من محفظة المدفوعات إلى رصيد الخدمات: قيد خصم في المحفظة (متاح فورًا فيُنقص المتاح للتسوية) وإضافة إلى الرصيد.
     *
     * @throws InsufficientBalance
     */
    public static function fromStore(Establishment|int $est, float $amount, ?int $userId = null, ?string $note = null): ServiceWalletEntry
    {
        $id = self::id($est);
        $amount = round($amount, 2);

        return DB::transaction(function () use ($id, $amount, $userId, $note) {
            self::wallet($id, true); // يقفل الرصيد قبل قراءة المتاح، فلا يحوّل طلبان المبلغ نفسه
            $available = self::storeAvailable($id);
            if ($amount <= 0 || $available + 0.004 < $amount) {
                throw new InsufficientBalance($available, $amount);
            }
            $row = StoreWalletEntry::create(['establishment_id' => $id, 'kind' => 'services', 'amount' => -$amount, 'available_at' => now(),
                'description' => mb_substr(__('تحويل إلى رصيد الخدمات'), 0, 160)]);

            return self::move($id, 'transfer', $amount, ['source' => 'store_wallet', 'reference' => 'SWE-'.$row->id, 'note' => $note, 'user_id' => $userId]);
        });
    }

    /** شحن مدفوع إلكترونيًا (Billing::fulfil لغرض wallet)، مرة واحدة لكل دفعة */
    public static function topup(OnlinePayment $p): ServiceWalletEntry
    {
        return ServiceWalletEntry::query()->where('online_payment_id', $p->id)->where('type', 'topup')->first()
            ?? self::move($p->establishment_id, 'topup', (float) $p->amount, [
                'source' => in_array($p->method, ['mada', 'card', 'applepay'], true) ? $p->method : 'card', 'online_payment_id' => $p->id,
                'reference' => $p->merchant_reference, 'user_id' => $p->user_id, 'note' => $p->recurring ? __('شحن تلقائي') : null,
            ]);
    }

    /**
     * رد خصم إلى الرصيد (كله أو بعضه) من المنصة أو عند إلغاء شحنة: حركة «استرداد» مرتبطة بالأصل، ولا يُرد أكثر مما خُصم.
     *
     * @throws \InvalidArgumentException
     */
    public static function refund(ServiceWalletEntry $entry, float $amount, string $reason, ?string $by = null): ServiceWalletEntry
    {
        return DB::transaction(function () use ($entry, $amount, $reason, $by) {
            $entry = ServiceWalletEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $entry->refundable() + 0.004) {
                throw new \InvalidArgumentException(__('أقصى ما يمكن رده :amount ريال.', ['amount' => number_format($entry->refundable(), 2)]));
            }
            $entry->forceFill(['refunded' => round((float) $entry->refunded + $amount, 2)])->save();

            return self::move($entry->establishment_id, 'refund', $amount, [
                'refund_of_id' => $entry->id, 'online_order_id' => $entry->online_order_id, 'source' => 'platform', 'note' => $reason, 'by_name' => $by,
            ]);
        });
    }

    /** تعديل من المنصة بسبب (موجب أو سالب)، أو شحن بتحويل بنكي مع مرجعه */
    public static function adjust(Establishment|int $est, float $amount, string $reason, ?string $by, ?string $reference = null, bool $bank = false): ServiceWalletEntry
    {
        return self::move($est, $bank ? 'topup' : 'adjust', $amount, ['source' => $bank ? 'bank' : 'platform', 'note' => $reason, 'by_name' => $by, 'reference' => $reference], true);
    }

    /**
     * تكلفة بوليصة شحن عبر لفين: من رصيد الخدمات ما يكفي منها، والباقي من محفظة المدفوعات كما كان.
     *
     * @return float ما خُصم من الرصيد
     */
    public static function chargeShipment(int $estId, int $orderId, float $cost, string $description): float
    {
        return DB::transaction(function () use ($estId, $orderId, $cost, $description) {
            $w = self::wallet($estId, true);
            $take = round(min(max(0.0, (float) $w->balance), $cost), 2);
            if ($take > 0) {
                self::move($estId, 'shipment', -$take, ['online_order_id' => $orderId, 'note' => $description]);
            }

            return $take;
        });
    }

    /** إلغاء شحنة: يُرد إلى الرصيد ما خُصم منه لها (والباقي ترده محفظة المدفوعات) */
    public static function refundShipment(int $orderId, string $reason): float
    {
        $back = 0.0;
        ServiceWalletEntry::query()->where('online_order_id', $orderId)->where('type', 'shipment')->orderBy('id')->get()
            ->each(function (ServiceWalletEntry $e) use ($reason, &$back) {
                if (($left = $e->refundable()) > 0) {
                    self::refund($e, $left, $reason);
                    $back += $left;
                }
            });

        return round($back, 2);
    }

    /**
     * تنبيه انخفاض الرصيد (أمر billing:renew كل ساعة): حين يقل عن حد المالك، أو عما يلزم لتجديد قريب من الرصيد، مرة حتى يُشحن.
     * والشحن التلقائي من البطاقة المحفوظة حين يقل عن حده (مرة كل يوم على الأكثر إن فشل).
     */
    public static function watch(\App\Payments\Billing $billing): array
    {
        $out = ['alerted' => 0, 'topped' => 0];
        ServiceWallet::query()->orderBy('id')->each(function (ServiceWallet $w) use ($billing, &$out) {
            // بعد محاولة فاشلة ينتظر يومًا، وبعد ناجحة ساعة (فلا يتكرر الشحن قبل أن يُصرف)
            $wait = $w->auto_topup_error ? now()->subDay() : now()->subHour();
            if ($w->auto_topup && $w->auto_topup_amount > 0 && (float) $w->balance < (float) $w->auto_topup_below && (! $w->auto_topup_at || $w->auto_topup_at->lt($wait))) {
                $out['topped'] += (int) $billing->autoTopup($w);

                return;
            }
            $need = self::upcoming($w->establishment_id);
            $low = (float) $w->balance < (float) $w->low_alert || ($w->renew_source === 'wallet' && $need > 0 && self::spendable($w->establishment_id) + 0.004 < $need);
            if ($low && ! $w->low_notified_at && ($w->balance > 0 || ServiceWalletEntry::query()->where('establishment_id', $w->establishment_id)->exists())) {
                $owners = User::query()->where('establishment_id', $w->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                if ($owners->isNotEmpty()) {
                    Notification::send($owners, new ServiceBalanceLow($w, $need));
                }
                $w->forceFill(['low_notified_at' => now()])->save();
                $out['alerted']++;
            }
        });

        return $out;
    }

    /** ما يُخصم من الرصيد في التجديدات التلقائية خلال أيام التذكير القادمة (الاشتراك والإضافات) */
    public static function upcoming(int $estId): float
    {
        $until = now()->addDays(Reminders::DAYS_BEFORE);
        $sum = 0.0;
        $sub = \App\Models\Subscription::query()->with('plan')->where('establishment_id', $estId)->where('status', 'active')->where('auto_renew', true)
            ->whereNull('cancel_requested_at')->whereNotNull('ends_at')->where('ends_at', '<=', $until)->first();
        if ($sub?->plan?->is_active) {
            $sum += (float) (PlanPricing::forSubscription($sub, $sub->plan, $sub->cycle)['total'] ?? 0);
        }
        \App\Models\AddonSubscription::query()->where('establishment_id', $estId)->whereIn('cycle', ['monthly', 'yearly'])->where('auto_renew', true)
            ->whereNull('cancelled_at')->whereNotNull('ends_at')->where('ends_at', '<=', $until)->get()
            ->each(function ($a) use (&$sum) {
                $sum += \App\Support\Addons::price($a->addon_key, $a->cycle);
            });

        return round($sum, 2);
    }

    private static function id(Establishment|int $est): int
    {
        return $est instanceof Establishment ? $est->id : $est;
    }
}
