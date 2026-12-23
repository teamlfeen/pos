<?php

namespace App\Platform;

use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\DB;

/**
 * ما يُضاف أثناء الفترة المدفوعة (TAS-3498): الصندوق والمستخدمون فوق المشمول، والفرع، والخدمة. لا يُرفض شيء ولا يُدفع في اللحظة:
 * فرق سعر المدة (بعد الخصومات) بنسبة ما بقي من الفترة يُسجّل بندًا في الفاتورة القادمة، وإن أُزيل قبلها يُلغى البند أو يُنقص.
 * يعمل فقط لاشتراك بالخدمات مدفوع وساري، دفعته الأخيرة محسوبة بالخدمات (فيها state_total). التجربة لا بنود لها: أول دفعة بالأعداد كاملة.
 */
class ExtraCharges
{
    /**
     * سياق الفترة الحالية: الاشتراك والدفعة ونسبة المدة المتبقية والسعر المغطى وآخر حالة، أو null.
     *
     * @return array{sub: Subscription, pay: SubscriptionPayment, fraction: float, covered: float, state: array}|null
     */
    public static function context(int $estId, bool $lock = false): ?array
    {
        $sub = Subscription::query()->where('establishment_id', $estId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $sub || ! $sub->services || $sub->status !== 'active' || ! $sub->ends_at?->isFuture()) {
            return null;
        }
        $pay = SubscriptionPayment::query()->where('establishment_id', $estId)->orderByDesc('period_to')->orderByDesc('id')->first();
        if (! $pay || ($pay->breakdown['pricing'] ?? null) !== 'services' || ! isset($pay->breakdown['state_total']) || ! $pay->period_from || ! $pay->period_to) {
            return null;
        }
        $len = ($pay->period_to->getTimestamp() - $pay->period_from->getTimestamp()) / max(1, (int) $pay->periods);
        if ($len <= 0) {
            return null;
        }
        $fraction = round(max(0, $sub->ends_at->getTimestamp() - now()->getTimestamp()) / $len, 6);
        $last = SubscriptionCharge::query()->where('subscription_id', $sub->id)->whereNull('voided_at')->where('created_at', '>=', $pay->created_at)->latest('id')->first();

        return [
            'sub' => $sub, 'pay' => $pay, 'fraction' => $fraction,
            'covered' => $last ? (float) $last->after_total : (float) $pay->breakdown['state_total'],
            'state' => $last ? $last->state : ['services' => $pay->breakdown['services'] ?? [], ...($pay->breakdown['counts'] ?? [])],
            // تُحسب الزيادة بتسعير الدفعة نفسها: الموحد (وهل هي تجديد) أو القديم حسب الخدمة (TAS-3635)
            'opts' => ['renewal' => (bool) ($pay->breakdown['renewal'] ?? false), 'legacy' => ! ($pay->breakdown['unified'] ?? false)],
        ];
    }

    /** يطابق بنود الفاتورة القادمة مع الحالة الآن: بند جديد للزيادة، أو إلغاء/إنقاص ما لم يُفوتر عند النقص */
    public static function sync(int $estId): ?SubscriptionCharge
    {
        return DB::transaction(function () use ($estId) {
            if (! $ctx = self::context($estId, true)) {
                return null;
            }
            $sub = $ctx['sub'];
            $q = ServicePricing::quote((array) $sub->services, $sub->cycle, ServicePricing::counts($estId), $ctx['opts']);
            $now = self::effective($ctx, (float) $q['state_total']);
            $state = ['services' => $q['services'], ...$q['counts']];
            if ($now > $ctx['covered'] + 0.004) {
                if ($ctx['fraction'] <= 0) {
                    return null;
                }

                return SubscriptionCharge::create([
                    'establishment_id' => $estId, 'subscription_id' => $sub->id, 'added' => self::diff($ctx['state'], $state, $sub->cycle, $ctx['opts']), 'state' => $state,
                    'before_total' => $ctx['covered'], 'after_total' => $now, 'fraction' => $ctx['fraction'],
                    'amount' => round(($now - $ctx['covered']) * $ctx['fraction'], 2), 'period_to' => $sub->ends_at,
                ]);
            }
            if ($now < $ctx['covered'] - 0.004) {
                // ما أُزيل قبل الفاتورة لا يُحسب عليه: من أحدث البنود غير المفوترة في هذه الفترة
                $open = SubscriptionCharge::query()->where('subscription_id', $sub->id)->pending()->where('created_at', '>=', $ctx['pay']->created_at)->latest('id')->get();
                foreach ($open as $c) {
                    if ($now <= (float) $c->before_total + 0.004) {
                        $c->update(['voided_at' => now()]);

                        continue;
                    }
                    $c->update(['after_total' => $now, 'state' => $state, 'amount' => round(($now - (float) $c->before_total) * $c->fraction, 2)]);
                    break;
                }
            }

            return null;
        });
    }

    /** ما سيُضاف إلى الفاتورة القادمة لو أُضيف واحد من النوع (registers | users | branches)، أو null إن لم ينطبق */
    public static function preview(int $estId, string $kind): ?float
    {
        if (! $ctx = self::context($estId)) {
            return null;
        }
        $sub = $ctx['sub'];
        $counts = ServicePricing::counts($estId);
        $now = self::effective($ctx, ServicePricing::quote((array) $sub->services, $sub->cycle, $counts, $ctx['opts'])['state_total']);
        $counts[$kind] = ($counts[$kind] ?? 0) + 1;
        $next = self::effective($ctx, ServicePricing::quote((array) $sub->services, $sub->cycle, $counts, $ctx['opts'])['state_total']);

        return round(max(0, $next - max($ctx['covered'], $now)) * $ctx['fraction'], 2);
    }

    /** ما سيُضاف لو صارت الخدمات هذه (لتغيير الخدمات من صفحة الاشتراك) */
    public static function previewServices(int $estId, array $keys): ?float
    {
        if (! $ctx = self::context($estId)) {
            return null;
        }
        $next = self::effective($ctx, ServicePricing::quote($keys, $ctx['sub']->cycle, ServicePricing::counts($estId), $ctx['opts'])['state_total']);

        return round(max(0, $next - $ctx['covered']) * $ctx['fraction'], 2);
    }

    /**
     * سعر الحالة الآن مقابل ما دُفع: المدفوع وفرق الحالتين بالأسعار الحالية (TAS-3866). فتغيّر الأسعار أثناء الفترة
     * (مثل سعر الفرع) لا يُحمّل على ما دُفع من قبل، وما يُضاف بعده يُحسب بسعره الحالي.
     */
    private static function effective(array $ctx, float $total): float
    {
        $state = $ctx['state'];
        $paid = ServicePricing::quote((array) ($state['services'] ?? []), $ctx['sub']->cycle, $state, $ctx['opts'])['state_total'];

        return round($ctx['covered'] + $total - $paid, 2);
    }

    /** ما زاد بين حالتين: الخدمات المضافة وزيادة الفروع والصناديق والمستخدمين */
    private static function diff(array $from, array $to, string $cycle, array $opts = []): array
    {
        // الصناديق والمستخدمون بما زاد على المشمول (لا بالعدد كله: الصندوق الثاني مشمول)
        $q = fn (array $st) => ServicePricing::quote((array) ($st['services'] ?? []), $cycle, $st, $opts);
        [$a, $b] = [$q($from), $q($to)];
        $out = ['services' => array_values(array_diff($to['services'] ?? [], $from['services'] ?? []))];
        foreach (['branches' => [(int) ($from['branches'] ?? 1), (int) ($to['branches'] ?? 1)], 'registers' => [$a['extra_registers'], $b['extra_registers']], 'users' => [$a['extra_users'], $b['extra_users']]] as $k => [$x, $y]) {
            if ($y > $x) {
                $out[$k] = $y - $x;
            }
        }

        return $out;
    }
}
