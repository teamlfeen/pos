<?php

namespace App\Payments;

use App\Models\AddonSubscription;
use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\RenewalResult;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Payments as LfeenPayments;
use App\Platform\AddonLedger;
use App\Platform\Marketing;
use App\Platform\PlanPricing;
use App\Platform\SubscriptionBilling;
use App\Services\MessageCredits;
use App\Support\Addons;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * الدفع الإلكتروني لاشتراك المنصة والإضافات المدفوعة:
 * بدء الدفع (صفحة COPYandPAY)، والتحقق من النتيجة من الخادم أو الـ webhook، وتنفيذ ما دُفع له مرة واحدة،
 * وحفظ البطاقة، والتجديد التلقائي منها مع إعادة المحاولة والتنبيه.
 * حين تُضبط منشأة المنصة لدى بوابة دفع لفين (TAS-3042) يمر الدفع بصفحة لفين: «ادفع الآن» يحوّل إليها مباشرة،
 * فتُدخل البطاقة مرة واحدة هناك، والنتيجة من لفين (payment_intents) لا من رابط الرجوع. ولا تُحفظ بطاقة من هذا المسار.
 */
class Billing
{
    public function __construct(private HyperPay $gateway, private SubscriptionBilling $subscriptions, private LfeenPayments $lfeen) {}

    /** مفتاح تشغيل الدفع الإلكتروني لاشتراكات المنصة في لوحة المنصة (TAS-3067) */
    public const SETTING = 'billing_payments';

    /**
     * الدفع الإلكتروني للاشتراكات والإضافات ورصيد الرسائل مفعّل من لوحة المنصة (مطفأ افتراضيًا حتى إشعار آخر، TAS-3067).
     * المطفأ يعطّل الدفع في صفحة الاشتراك بتنبيه (لا تحويل بنكي، طلب حسن 05/12)، ويوقف الخصم التلقائي من البطاقات المحفوظة.
     */
    public static function online(): bool
    {
        return (bool) (PlatformSetting::get(self::SETTING)['on'] ?? config('hyperpay.billing_online', false));
    }

    /**
     * وسائل الدفع الإلكتروني المتاحة للاشتراك: HyperPay بمفاتيح المنصة مباشرة (أو صفحة لفين إن ضُبط لها تاجر المنصة صراحةً)،
     * بلا Apple Pay (طلب حسن 05/12) @return list<string>
     */
    public function methods(): array
    {
        if (! self::online()) {
            return [];
        }

        return array_values(array_diff($this->lfeen->billingMethods() ?: ($this->gateway->enabled() ? $this->gateway->methods() : []), ['applepay']));
    }

    /** هل يمر دفع الاشتراك بصفحة بوابة دفع لفين */
    public function viaLfeen(): bool
    {
        return $this->lfeen->billingMerchant() !== null;
    }

    /**
     * يبدأ دفعة من المالك ويهيّئ صفحة الدفع لدى HyperPay.
     *
     * @throws GatewayException
     */
    public function start(Establishment $est, User $user, string $purpose, string $cycle, string $method, bool $saveCard, ?Plan $plan = null, ?string $addonKey = null, ?string $ip = null, ?array $pack = null, ?\App\Models\ServiceOrder $order = null): OnlinePayment
    {
        $amount = match ($purpose) {
            'addon' => Addons::price((string) $addonKey, $cycle),
            'credits' => (float) ($pack['amount'] ?? 0), // باقة رصيد الرسائل (TAS-2883)
            'service' => (float) $order?->price, // خدمة من المنصة بسعر طلبها (TAS-3147)
            default => ($q = $this->planQuote($est, $plan, $cycle))['total'], // حسب فئة النشاط والأنشطة الإضافية (TAS-3164)
        };
        if ($amount <= 0) {
            throw new GatewayException(__('هذه المدة غير متاحة.'));
        }
        $mk = $this->marketerFields($est, $purpose, $plan?->id, $cycle, $amount);
        $amount = $mk['amount'];

        $merchant = $this->lfeen->billingMerchant();
        $payment = OnlinePayment::create([
            'establishment_id' => $est->id, 'purpose' => $purpose, 'plan_id' => $purpose === 'subscription' ? $plan->id : null,
            'addon_key' => $purpose === 'addon' ? $addonKey : null, 'cycle' => $cycle, 'amount' => $amount, 'credits' => $purpose === 'credits' ? MessageCredits::packCredits($pack) : null, 'service_order_id' => $purpose === 'service' ? $order?->id : null, 'breakdown' => $purpose === 'subscription' ? $q : null, 'currency' => config('hyperpay.currency'),
            'method' => $method, 'save_card' => ! $merchant && $saveCard && HyperPay::canSave($method), 'merchant_reference' => $this->reference(),
            'user_id' => $user->id, 'source' => 'owner', ...$mk['fields'],
        ]);
        if ($merchant) {
            return $this->startLfeen($payment, $merchant, $est, $user);
        }

        try {
            $checkout = $this->gateway->prepareCheckout($payment, $this->customer($est, $user, $ip));
        } catch (\Throwable $e) {
            report($e);
            $payment->update(['status' => 'failed', 'result_code' => $e instanceof GatewayException ? $e->resultCode : null, 'result_message' => Str::limit($e->getMessage(), 250)]);

            throw $e instanceof GatewayException ? $e : new GatewayException($e->getMessage());
        }
        $payment->update(['checkout_id' => $checkout['id'], 'integrity' => $checkout['integrity'], 'entity_id' => $checkout['entity']]);

        return $payment;
    }

    /** ينشئ نية الدفع على منشأة المنصة لدى لفين، فيُحوَّل المالك إلى redirect_url */
    private function startLfeen(OnlinePayment $payment, string $merchant, Establishment $est, User $user): OnlinePayment
    {
        $what = match ($payment->purpose) {
            'addon' => __(Addons::name((string) $payment->addon_key)),
            'credits' => __('رصيد الرسائل'),
            'service' => $payment->serviceOrder?->title() ?? __('خدمة'),
            default => $payment->plan?->name ?? __('الاشتراك'),
        };
        try {
            return $this->lfeen->create($payment, route('subscription.result', $payment), route('subscription.result', $payment),
                ['name' => $user->name, 'email' => $user->email], $est->name.' — '.$what, $merchant);
        } catch (\Throwable $e) {
            report($e);
            $payment->update(['status' => 'failed', 'gateway' => 'lfeen', 'result_code' => $e instanceof LfeenPaymentsException ? Str::limit((string) $e->errorCode, 20, '') : null, 'result_message' => Str::limit($e->getMessage(), 250)]);

            throw new GatewayException($e->getMessage());
        }
    }

    /** صفحة النتيجة: يسأل HyperPay أو لفين عن النتيجة (مرة واحدة إن لم تصل بالـ webhook) */
    public function verify(OnlinePayment $payment): OnlinePayment
    {
        if (! $payment->isFinal() && $payment->gateway === 'lfeen' && $payment->gateway_id) {
            return $this->verifyLfeen($payment);
        }
        if ($payment->isFinal() || ! $payment->checkout_id) {
            return $payment;
        }
        try {
            $data = $this->gateway->checkoutStatus($payment);
        } catch (\Throwable $e) {
            report($e);

            return $payment;
        }
        // 200.300.404 = صفحة الدفع انتهت أو لم تُعرف، لا أن الدفع رُفض: يُبحث عن العملية بمرجعنا (درس إقامتك)
        if (str_starts_with((string) data_get($data, 'result.code'), '200.300.404')) {
            $charge = $this->gateway->findCharge($payment);
            $code = (string) data_get($charge, 'result.code', '');
            if ($charge === null || HyperPay::classify($code) === 'pending') {
                return $payment; // لا جواب أو ما زالت في 3DS: تُتابَع لاحقًا
            }
            if (str_starts_with($code, '700.400.580')) {
                $payment->update(['status' => 'expired', 'result_code' => '700.400.580', 'result_message' => 'No transaction for this checkout']);

                return $payment;
            }
            $data = $charge;
        }

        return $this->complete($payment, $data);
    }

    /**
     * يطبّق نتيجة HyperPay على الدفعة مرة واحدة فقط (الصفحة والـ webhook قد يصلان معًا):
     * الناجحة تمدد الاشتراك أو الإضافة وتحفظ البطاقة، بعد مطابقة المبلغ والعملة والمرجع.
     */
    public function complete(OnlinePayment $payment, array $data): OnlinePayment
    {
        $oldCards = [];
        $payment = DB::transaction(function () use ($payment, $data, &$oldCards) {
            $p = OnlinePayment::whereKey($payment->id)->lockForUpdate()->first();
            if ($p->status === 'paid') {
                return $p;
            }
            $code = (string) data_get($data, 'result.code', '');
            $status = HyperPay::classify($code);
            $message = (string) data_get($data, 'result.description', '');
            if ($status === 'paid' && ! $this->matches($p, $data)) {
                Log::warning('HyperPay: mismatched payment', ['payment' => $p->id, 'amount' => data_get($data, 'amount'), 'currency' => data_get($data, 'currency'), 'ref' => data_get($data, 'merchantTransactionId')]);
                [$status, $message] = ['failed', 'Amount or reference mismatch'];
            }
            // نتيجة «معلّقة» لصفحة لم يُدفع فيها شيء بعد لا تغيّر دفعة لم تبدأ
            if ($status === 'pending' && $p->status === 'initiated' && ! data_get($data, 'id')) {
                return $p;
            }
            $p->fill([
                'status' => $status, 'result_code' => Str::limit($code, 20, ''), 'result_message' => Str::limit($message, 250),
                'gateway_id' => data_get($data, 'id', $p->gateway_id), 'brand' => data_get($data, 'paymentBrand', $p->brand),
                'last4' => data_get($data, 'card.last4Digits', $p->last4),
            ]);
            if ($status !== 'paid') {
                $p->save();

                return $p;
            }
            $p->paid_at = now();
            if ($p->save_card && ($reg = data_get($data, 'registrationId'))) {
                $oldCards = PaymentCard::query()->where('establishment_id', $p->establishment_id)->get()->all();
                PaymentCard::query()->whereKey(array_map(fn ($c) => $c->id, $oldCards))->delete();
                $card = PaymentCard::create([
                    'establishment_id' => $p->establishment_id, 'registration_id' => $reg, 'method' => $p->method,
                    'brand' => data_get($data, 'paymentBrand'), 'last4' => data_get($data, 'card.last4Digits'),
                    'expiry_month' => (int) data_get($data, 'card.expiryMonth') ?: null, 'expiry_year' => (int) data_get($data, 'card.expiryYear') ?: null,
                    'holder' => Str::limit((string) data_get($data, 'card.holder'), 120, '') ?: null,
                    'initial_transaction_id' => data_get($data, 'standingInstruction.initialTransactionId') ?: data_get($data, 'id'),
                    'created_by' => $p->user_id,
                ]);
                $p->payment_card_id = $card->id;
                Subscription::query()->where('establishment_id', $p->establishment_id)->update(['auto_renew' => true]);
                AddonSubscription::query()->where('establishment_id', $p->establishment_id)->whereNull('cancelled_at')->update(['auto_renew' => true]);
            }
            $this->fulfil($p);
            $p->save();

            return $p;
        });

        foreach ($oldCards as $card) {
            $this->gateway->deleteCard($card);
        }

        return $payment;
    }

    /** نتيجة دفعة لفين من GET payment_intents (مع مطابقة المبلغ والعملة والمرجع)، وتنفيذ ما دُفع له مرة واحدة */
    private function verifyLfeen(OnlinePayment $payment): OnlinePayment
    {
        try {
            $r = $this->lfeen->status($payment);
        } catch (\Throwable $e) {
            report($e);

            return $payment;
        }
        if ($r['status'] === 'initiated') {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $r) {
            $p = OnlinePayment::whereKey($payment->id)->lockForUpdate()->first();
            if ($p->isFinal()) {
                return $p;
            }
            $p->fill(['status' => $r['status']] + $r['fields']);
            if ($r['status'] === 'paid') {
                $p->paid_at = now();
                $this->fulfil($p);
            }
            $p->save();

            return $p;
        });
    }

    /** ما دُفع له: تمديد الاشتراك أو الإضافة */
    private function fulfil(OnlinePayment $p): void
    {
        if ($p->purpose === 'service') {
            \App\Platform\ServiceOrders::paid($p); // يدخل الطلب طابور فريق المنصة (TAS-3147)

            return;
        }
        if ($p->purpose === 'credits') {
            MessageCredits::move($p->establishment_id, 'topup', (float) $p->credits, __('شحن :amount ريال', ['amount' => number_format((float) $p->amount, 2)]), null, $p);

            return;
        }
        if ($p->purpose === 'addon') {
            $sub = AddonSubscription::query()->where('establishment_id', $p->establishment_id)->where('addon_key', $p->addon_key)->lockForUpdate()->first()
                ?? new AddonSubscription(['establishment_id' => $p->establishment_id, 'addon_key' => $p->addon_key]);
            $wasPaid = $sub->exists && in_array($sub->cycle, ['monthly', 'yearly', 'once'], true);
            if ($p->cycle === 'once') {
                // شراء لمرة واحدة: لا ينتهي ولا يتجدد (TAS-2882)
                $sub->fill(['cycle' => 'once', 'price' => $p->amount, 'ends_at' => null, 'auto_renew' => false]);
            } else {
                $from = $sub->recurring() && $sub->ends_at && $sub->ends_at->isFuture() ? $sub->ends_at->copy() : now();
                $sub->fill([
                    'cycle' => $p->cycle, 'price' => $p->amount, 'ends_at' => $from->addMonthsNoOverflow(Plan::CYCLE_MONTHS[$p->cycle] ?? 1),
                    'auto_renew' => $sub->exists && $sub->recurring() ? ($sub->auto_renew || $p->payment_card_id !== null || $p->recurring) : PaymentCard::query()->where('establishment_id', $p->establishment_id)->exists(),
                ]);
            }
            $sub->fill(['started_at' => $wasPaid ? ($sub->started_at ?? now()) : now(), 'cancelled_at' => null, 'renew_attempts' => 0, 'next_renew_at' => null, 'renew_error' => null, 'reminded_for' => null])->save();
            AddonLedger::paid($p, $sub, $wasPaid);
            // تظهر شاشاتها في القائمة فور الدفع
            Addons::enableFor(Establishment::query()->find($p->establishment_id), $p->addon_key);

            return;
        }

        $sub = Subscription::query()->where('establishment_id', $p->establishment_id)->first();
        if (! $sub) {
            return;
        }
        $record = $this->subscriptions->record($sub, [
            'plan_id' => $p->plan_id, 'cycle' => $p->cycle, 'periods' => 1, 'amount' => $p->amount,
            'method' => $p->method === 'card' ? 'card' : $p->method, 'reference' => Str::limit((string) ($p->gateway_id ?: $p->merchant_reference), 100, ''),
            'note' => $p->recurring ? 'تجديد تلقائي' : null,
            'marketer_id' => $p->marketer_id, 'list_amount' => $p->list_amount, 'discount' => (float) $p->discount, 'breakdown' => $p->breakdown,
        ], null, $p->id);
        $p->subscription_payment_id = $record->id;
    }

    /** سعر الاشتراك للمنشأة: بشروط اشتراكها المحفوظة إن وُجد، وإلا حسب فئتها وأنشطتها */
    private function planQuote(Establishment $est, ?Plan $plan, string $cycle): array
    {
        if (! $plan) {
            return ['total' => 0.0];
        }
        $sub = Subscription::query()->where('establishment_id', $est->id)->first();

        return $sub ? PlanPricing::forSubscription($sub->setRelation('establishment', $est), $plan, $cycle) : PlanPricing::forEstablishment($plan, $cycle, $est);
    }

    /**
     * خصم المسوّق على الاشتراك (TAS-2975): المبلغ بعد الخصم وحقول الدفعة.
     *
     * @return array{amount: float, fields: array}
     */
    private function marketerFields(Establishment $est, string $purpose, ?int $planId, string $cycle, float $amount): array
    {
        $q = $purpose === 'subscription' && $planId ? Marketing::quote($est, $planId, $cycle, $amount) : null;

        return $q && $q['discount'] > 0 && $q['discount'] < $amount
            ? ['amount' => round($amount - $q['discount'], 2), 'fields' => ['marketer_id' => $q['marketer']->id, 'list_amount' => $amount, 'discount' => $q['discount']]]
            : ['amount' => $amount, 'fields' => $q ? ['marketer_id' => $q['marketer']->id, 'list_amount' => $amount, 'discount' => 0] : []];
    }

    private function matches(OnlinePayment $p, array $data): bool
    {
        $amount = data_get($data, 'amount');
        $currency = data_get($data, 'currency');
        $ref = data_get($data, 'merchantTransactionId');

        return $amount !== null && abs((float) $amount - (float) $p->amount) < 0.005
            && ($currency === null || strtoupper((string) $currency) === strtoupper($p->currency))
            && ($ref === null || $ref === $p->merchant_reference);
    }

    /**
     * التجديد التلقائي (أمر billing:renew كل ساعة): يخصم من البطاقة المحفوظة قبل نهاية الفترة،
     * ويعيد المحاولة حسب hyperpay.retry_hours، وينبّه المالك عند كل فشل، والمشرفين عند استنفاد المحاولات.
     *
     * @return array{renewed:int, failed:int}
     */
    public function renewDue(): array
    {
        $now = now();
        $horizon = $now->copy()->addHours((int) config('hyperpay.renew_before_hours'));
        $maxAttempts = 1 + count((array) config('hyperpay.retry_hours'));
        $grace = (int) config('platform.grace_days');
        $out = ['renewed' => 0, 'failed' => 0];
        if (! self::online()) {
            return $out;
        }

        $due = fn ($q) => $q->where('auto_renew', true)->whereNotNull('ends_at')->where('ends_at', '<=', $horizon)
            ->where('ends_at', '>', $now->copy()->subDays($grace))->where('renew_attempts', '<', $maxAttempts)
            ->where(fn ($w) => $w->whereNull('next_renew_at')->orWhere('next_renew_at', '<=', $now));

        Subscription::query()->with('plan')->where('status', 'active')->whereNull('cancel_requested_at')->tap($due)->orderBy('id')
            ->each(function (Subscription $sub) use (&$out) {
                $plan = $sub->plan;
                $q = $plan?->is_active ? PlanPricing::forSubscription($sub, $plan, $sub->cycle) : null;
                $amount = $q['total'] ?? 0;
                $mk = $amount > 0 ? $this->marketerFields(Establishment::query()->find($sub->establishment_id), 'subscription', $plan->id, $sub->cycle, $amount) : ['amount' => $amount, 'fields' => []];
                $ok = $this->renew($sub, 'subscription', $mk['amount'], fn () => ['plan_id' => $plan->id, 'cycle' => $sub->cycle, 'breakdown' => $q, ...$mk['fields']]);
                $out[$ok ? 'renewed' : 'failed']++;
            });

        AddonSubscription::query()->whereIn('cycle', ['monthly', 'yearly'])->whereNull('cancelled_at')->tap($due)->orderBy('id')
            ->each(function (AddonSubscription $sub) use (&$out) {
                if (! \App\Support\AddonPolicy::renewable($sub->addon_key)) {
                    // أوقفتها المنصة (TAS-3074): لا تتجدد، ويبقى المدفوع ساريًا حتى نهايته إن أبقت المنصة المشتركين
                    $sub->update(['auto_renew' => false]);
                    \App\Models\AddonEvent::log($sub->establishment_id, $sub->addon_key, 'renew_stopped', ['cycle' => $sub->cycle, 'amount' => 0, 'ends_at' => $sub->ends_at, 'online_payment_id' => null, 'user_id' => null, 'note' => 'أوقفت المنصة الإضافة']);

                    return;
                }
                $ok = $this->renew($sub, 'addon', Addons::price($sub->addon_key, $sub->cycle), fn () => ['addon_key' => $sub->addon_key, 'cycle' => $sub->cycle]);
                $out[$ok ? 'renewed' : 'failed']++;
            });

        return $out;
    }

    /** @param  Subscription|AddonSubscription  $sub */
    private function renew(Model $sub, string $purpose, float $amount, \Closure $fields): bool
    {
        $card = PaymentCard::query()->where('establishment_id', $sub->establishment_id)->latest('id')->first();
        $error = match (true) {
            $amount <= 0 => __('المدة الحالية لم تعد متاحة للتجديد.'),
            ! $card => __('لا توجد بطاقة محفوظة.'),
            $card->expiresBefore(now()) => __('انتهت صلاحية البطاقة المحفوظة (:date).', ['date' => $card->expiryText()]),
            default => null,
        };
        $payment = null;
        if (! $error) {
            $payment = OnlinePayment::create($fields() + [
                'establishment_id' => $sub->establishment_id, 'purpose' => $purpose, 'amount' => $amount, 'currency' => config('hyperpay.currency'),
                'method' => $card->method, 'recurring' => true, 'merchant_reference' => $this->reference(), 'payment_card_id' => $card->id,
                'source' => 'renewal', 'brand' => $card->brand, 'last4' => $card->last4,
            ]);
            try {
                $data = $this->gateway->chargeCard($card, $payment);
            } catch (\Throwable $e) {
                report($e);
                $data = ['result' => ['code' => 'NETWORK', 'description' => 'Gateway unreachable']];
            }
            $payment = $this->complete($payment, $data);
            if ($payment->status === 'paid') {
                $sub->refresh()->forceFill(['renew_attempts' => 0, 'next_renew_at' => null, 'renew_error' => null])->save();
                $this->notifyOwners($sub->establishment_id, new RenewalResult($payment, 'renewed'));

                return true;
            }
            if ($payment->status === 'pending') {
                // تصل النتيجة بالـ webhook؛ لا خصم ثانٍ قبل مهلة المحاولة التالية
                $sub->forceFill(['next_renew_at' => now()->addHours((int) (config('hyperpay.retry_hours')[0] ?? 24))])->save();

                return false;
            }
            $error = HyperPay::message($payment->result_code) ?? __('رفض البنك العملية.');
        }

        $attempts = $sub->renew_attempts + 1;
        $retry = (array) config('hyperpay.retry_hours');
        $final = $attempts > count($retry) || ! $card || ($card && $card->expiresBefore(now())) || $amount <= 0;
        $sub->forceFill([
            'renew_attempts' => $final ? count($retry) + 1 : $attempts,
            'next_renew_at' => $final ? null : now()->addHours((int) $retry[$attempts - 1]),
            'renew_error' => Str::limit((string) $error, 250),
        ])->save();
        $this->notifyOwners($sub->establishment_id, new RenewalResult($payment, $final ? 'stopped' : 'failed', (string) $error, $purpose, $sub->next_renew_at, $sub));
        if ($sub instanceof AddonSubscription) {
            \App\Models\AddonEvent::log($sub->establishment_id, $sub->addon_key, $final ? 'renew_stopped' : 'renew_failed', ['cycle' => $sub->cycle, 'amount' => $amount, 'ends_at' => $sub->ends_at, 'online_payment_id' => $payment?->id, 'user_id' => null, 'note' => Str::limit((string) $error, 250)]);
        }
        if ($final) {
            $est = Establishment::query()->find($sub->establishment_id);
            $admins = PlatformAdmin::query()->where('is_active', true)->get();
            if ($est && $admins->isNotEmpty()) {
                Notification::send($admins, new PlatformEvent($est, 'تعذّر التجديد التلقائي', [
                    ($purpose === 'addon' ? 'الإضافة: '.Addons::name($sub->addon_key) : 'الاشتراك الأساسي').'، المبلغ '.number_format($amount, 2).' ريال.',
                    'السبب: '.$error,
                    'توقفت المحاولات، وأُبلغ المالك ليدفع من صفحة «الاشتراك».',
                ]));
            }
        }

        return false;
    }

    /**
     * الدفعات التي بدأها المالك ولم تعد نتيجتها (أغلق الصفحة مثلًا)، على طريقة إقامتك: تُسأل بعد انتهاء صفحة الدفع
     * (hyperpay.abandoned_after_minutes)، وverify يبحث بمرجعنا حين تكون الصفحة قد انتهت: لا عملية = منتهية (700.400.580)،
     * ومدفوعة = تُكمَّل، وما زالت في 3DS أو بلا رد = تُترك للمحاولة التالية. وما بقي بلا جواب يومًا كاملًا يُعلَّم منتهيًا.
     */
    public function reconcile(): int
    {
        $n = 0;
        OnlinePayment::query()->whereIn('status', ['initiated', 'pending'])->where('recurring', false)->where('purpose', '!=', 'store_order')
            ->where(fn ($q) => $q->whereNotNull('checkout_id')->orWhere(fn ($q) => $q->where('gateway', 'lfeen')->whereNotNull('gateway_id')))
            ->where('updated_at', '<=', now()->subMinutes(config('hyperpay.abandoned_after_minutes', 35)))->orderBy('id')->limit(100)
            ->each(function (OnlinePayment $p) use (&$n) {
                $n++;
                $p = $this->verify($p);
                if (! $p->isFinal() && $p->created_at->lte(now()->subDay())) {
                    $p->update(['status' => 'expired']);
                } elseif (! $p->isFinal()) {
                    $p->touch();
                }
            });

        return $n;
    }

    /** إيقاف البطاقة المحفوظة: تُحذف لدى HyperPay ويتوقف التجديد التلقائي */
    public function removeCard(PaymentCard $card): void
    {
        $this->gateway->deleteCard($card);
        $card->delete();
        Subscription::query()->where('establishment_id', $card->establishment_id)->update(['auto_renew' => false]);
        AddonSubscription::query()->where('establishment_id', $card->establishment_id)->update(['auto_renew' => false]);
    }

    private function notifyOwners(int $estId, RenewalResult $n): void
    {
        $owners = User::query()->where('establishment_id', $estId)->where('role', 'owner')->where('is_active', true)->get();
        if ($owners->isNotEmpty()) {
            Notification::send($owners, $n);
        }
    }

    private function reference(): string
    {
        return 'SBL'.now()->format('ymd').strtoupper(Str::random(10));
    }

    /** بيانات العميل والعنوان التي تطلبها HyperPay للتحقق ثلاثي الأبعاد (3DS2) */
    private function customer(Establishment $est, User $user, ?string $ip): array
    {
        $parts = preg_split('/\s+/u', trim($user->name)) ?: [];
        $given = $parts[0] ?? 'Owner';
        $surname = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $given;
        $addr = (array) ($est->address ?? []);
        $city = $addr['city'] ?? 'Riyadh';

        return [
            'email' => $user->email, 'given' => Str::limit($given, 48, ''), 'surname' => Str::limit($surname, 48, ''),
            'street' => Str::limit($addr['address_line'] ?? $addr['short_address'] ?? $city, 95, '') ?: $city,
            'city' => Str::limit($city, 48, ''), 'state' => Str::limit($city, 48, ''),
            'postcode' => preg_match('/^\d{5}$/', (string) ($addr['postal_code'] ?? '')) ? $addr['postal_code'] : '00000',
            'ip' => $ip,
        ];
    }
}
