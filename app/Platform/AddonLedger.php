<?php

namespace App\Platform;

use App\Models\AddonEvent;
use App\Models\AddonSubscription;
use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Notifications\AddonEnding;
use App\Support\Addons;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;

/**
 * سجل إضافات المنشآت (TAS-2882): تفعيل المجانية، وبدء التجربة، وتذكير التجديد، وإيراد الإضافات للوحة المنصة.
 * الشراء والاشتراك والتجديد يسجلها App\Payments\Billing عند الدفع.
 */
class AddonLedger
{
    /** تفعيل إضافة مجانية: يُنشئ سجلها أول مرة (أو يعيد الملغاة)، ولا يمس حقًا مدفوعًا قائمًا */
    public static function activated(Establishment $est, string $key, ?User $by): void
    {
        $sub = AddonSubscription::query()->where('establishment_id', $est->id)->where('addon_key', $key)->first();
        if (! $sub) {
            AddonSubscription::create(['establishment_id' => $est->id, 'addon_key' => $key, 'cycle' => 'free', 'price' => 0, 'started_at' => now()]);
        } elseif ($sub->cycle === 'free' && $sub->cancelled_at) {
            $sub->update(['cancelled_at' => null, 'started_at' => now()]);
        }
        AddonEvent::log($est->id, $key, 'activated', ['cycle' => Addons::isPaid($key) ? $sub?->cycle : 'free', 'user_id' => $by?->id]);
        Once::flush();
    }

    public static function deactivated(Establishment $est, string $key, ?User $by): void
    {
        AddonSubscription::query()->where('establishment_id', $est->id)->where('addon_key', $key)->where('cycle', 'free')->update(['cancelled_at' => now()]);
        AddonEvent::log($est->id, $key, 'deactivated', ['user_id' => $by?->id]);
        Once::flush();
    }

    /** تجربة مجانية مرة واحدة لكل منشأة: تُفعّل الإضافة حتى نهايتها، ثم تتوقف ما لم يشترك المالك */
    public static function startTrial(Establishment $est, string $key, ?User $by): AddonSubscription
    {
        return DB::transaction(function () use ($est, $key, $by) {
            $days = Addons::trialDays($key);
            $end = now()->addDays($days);
            $sub = AddonSubscription::query()->where('establishment_id', $est->id)->where('addon_key', $key)->lockForUpdate()->first()
                ?? new AddonSubscription(['establishment_id' => $est->id, 'addon_key' => $key]);
            $sub->fill(['cycle' => 'trial', 'price' => 0, 'started_at' => now(), 'ends_at' => $end, 'trial_ends_at' => $end, 'auto_renew' => false, 'cancelled_at' => null, 'reminded_for' => null])->save();
            AddonEvent::log($est->id, $key, 'trial', ['cycle' => 'trial', 'ends_at' => $end, 'user_id' => $by?->id]);
            Addons::enableFor($est, $key);

            return $sub;
        });
    }

    /**
     * سجل منشأة واحدة لصفحة الاشتراك ولوحة المنصة: الإضافات، والحركات، وآخر فاتورة لكل إضافة.
     *
     * @return array{addonSubs: \Illuminate\Support\Collection, addonEvents: \Illuminate\Support\Collection, addonInvoices: array}
     */
    public static function forEstablishment(int $estId): array
    {
        return [
            'addonSubs' => AddonSubscription::query()->where('establishment_id', $estId)->orderByDesc('started_at')->orderByDesc('id')->get(),
            'addonEvents' => AddonEvent::query()->where('establishment_id', $estId)->with('user:id,name')->latest()->latest('id')->limit(50)->get(),
            'addonInvoices' => OnlinePayment::query()->where('establishment_id', $estId)->where('purpose', 'addon')->where('status', 'paid')
                ->orderBy('id')->get()->keyBy('addon_key')->all(),
        ];
    }

    /** ما دُفع: شراء مرة واحدة أو اشتراك أول أو تجديد (من Billing::fulfil) */
    public static function paid(OnlinePayment $p, AddonSubscription $sub, bool $wasPaid): void
    {
        $event = match (true) {
            $p->cycle === 'once' => 'purchased',
            $p->source === 'renewal' || ($wasPaid && $sub->recurring()) => 'renewed',
            default => 'subscribed',
        };
        AddonEvent::log($p->establishment_id, $p->addon_key, $event, ['cycle' => $p->cycle, 'amount' => $p->amount, 'ends_at' => $sub->ends_at, 'online_payment_id' => $p->id, 'user_id' => $p->user_id]);
    }

    /**
     * تذكير المالك قبل نهاية الاشتراك الشهري/السنوي أو التجربة بـ Reminders::DAYS_BEFORE (مرة لكل تاريخ انتهاء)،
     * ويُذكر فيه هل ستتجدد تلقائيًا أم تتوقف إن لم يدفع.
     */
    public static function remind(): int
    {
        $now = now();
        $count = 0;
        AddonSubscription::query()->with('establishment')->whereIn('cycle', ['monthly', 'yearly', 'trial'])->whereNull('cancelled_at')
            ->where('ends_at', '>', $now)->where('ends_at', '<=', $now->copy()->addDays(Reminders::DAYS_BEFORE))
            ->orderBy('id')->each(function (AddonSubscription $sub) use (&$count) {
                if ($sub->reminded_for && $sub->reminded_for->equalTo($sub->ends_at)) {
                    return;
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                if ($owners->isNotEmpty() && $sub->establishment) {
                    Notification::send($owners, new AddonEnding($sub));
                    AddonEvent::log($sub->establishment_id, $sub->addon_key, 'reminded', ['cycle' => $sub->cycle, 'ends_at' => $sub->ends_at, 'user_id' => null]);
                    $count++;
                }
                $sub->forceFill(['reminded_for' => $sub->ends_at])->save();
            });

        return $count;
    }

    /**
     * إيراد الإضافات للوحة المنصة: المدفوع فعلًا حسب النوع (مرة واحدة، شهري، سنوي) والمصدر (أول دفعة أو تجديد)،
     * ولكل إضافة، وعدد المنشآت حسب الحالة الآن.
     *
     * @return array{types: array, addons: array, total: float, count: int, states: array}
     */
    public static function revenue(?CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = OnlinePayment::query()->where('purpose', 'addon')->where('status', 'paid')
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))->where('paid_at', '<', $to)
            ->reorder()->groupBy('addon_key', 'cycle', 'source')
            ->selectRaw('addon_key, cycle, source, COUNT(*) AS n, SUM(amount) AS total')->get();

        $types = [];
        foreach (['once', 'monthly', 'yearly'] as $c) {
            $types[$c] = ['count' => 0, 'total' => 0.0, 'new' => 0.0, 'renewal' => 0.0];
        }
        $addons = [];
        foreach ($rows as $r) {
            $c = $r->cycle;
            $types[$c] ??= ['count' => 0, 'total' => 0.0, 'new' => 0.0, 'renewal' => 0.0];
            $types[$c]['count'] += (int) $r->n;
            $types[$c]['total'] += (float) $r->total;
            $types[$c][$r->source === 'renewal' ? 'renewal' : 'new'] += (float) $r->total;
            $addons[$r->addon_key] ??= ['once' => 0.0, 'monthly' => 0.0, 'yearly' => 0.0, 'total' => 0.0, 'count' => 0];
            $addons[$r->addon_key][$c] = ($addons[$r->addon_key][$c] ?? 0) + (float) $r->total;
            $addons[$r->addon_key]['total'] += (float) $r->total;
            $addons[$r->addon_key]['count'] += (int) $r->n;
        }
        uasort($addons, fn ($a, $b) => $b['total'] <=> $a['total']);

        $states = array_fill_keys(array_keys(AddonSubscription::STATES), 0);
        $byCycle = array_fill_keys(array_keys(AddonSubscription::CYCLES), 0);
        AddonSubscription::query()->get()->each(function (AddonSubscription $s) use (&$states, &$byCycle) {
            $states[$s->state()]++;
            if ($s->isActive()) {
                $byCycle[$s->cycle] = ($byCycle[$s->cycle] ?? 0) + 1;
            }
        });

        return [
            'types' => $types, 'addons' => $addons, 'states' => $states, 'active' => $byCycle,
            'total' => round(array_sum(array_column($types, 'total')), 2), 'count' => array_sum(array_column($types, 'count')),
        ];
    }
}
