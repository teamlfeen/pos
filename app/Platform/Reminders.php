<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SubscriptionEnding;
use Illuminate\Support\Facades\Notification;

/** تنبيهات المنصة: انتهاء التجربة/الاشتراك للمالك، وأحداث المتاجر للمشرفين */
class Reminders
{
    /** قبل كم يوم من الانتهاء يُنبَّه المالك */
    public const DAYS_BEFORE = 3;

    /**
     * تنبيه واحد لكل تاريخ انتهاء (reminded_for)، فالتجديد يفتح تنبيهًا للفترة الجديدة.
     *
     * @return int عدد الاشتراكات التي أُرسل عنها تنبيه
     */
    public function expiring(): int
    {
        $now = now();
        $until = $now->copy()->addDays(self::DAYS_BEFORE);
        $count = 0;

        Subscription::query()
            ->with('establishment', 'plan')
            ->where(fn ($q) => $q
                ->where(fn ($t) => $t->where('status', 'trial')->where('trial_ends_at', '>', $now)->where('trial_ends_at', '<=', $until))
                ->orWhere(fn ($a) => $a->where('status', 'active')->where('ends_at', '>', $now)->where('ends_at', '<=', $until)))
            ->orderBy('id')
            ->each(function (Subscription $sub) use (&$count) {
                $end = $sub->endsOn();
                if ($sub->reminded_for && $sub->reminded_for->equalTo($end)) {
                    return;
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                if ($owners->isNotEmpty() && $sub->establishment) {
                    Notification::send($owners, new SubscriptionEnding($sub));
                    $count++;
                }
                $sub->forceFill(['reminded_for' => $end])->save();
            });

        return $count;
    }

    public function newStore(Establishment $store, User $owner, string $planName): void
    {
        $this->toAdmins(new PlatformEvent($store, 'متجر جديد سجّل في المنصة', [
            'المتجر: '.$store->name.(isset($store->address['city']) ? ' — '.$store->address['city'] : ''),
            'المالك: '.$owner->name.' ('.$owner->email.($owner->phone ? '، '.$owner->phone : '').')',
            'الباقة: '.$planName.'، وبدأت فترة التجربة '.config('platform.trial_days').' يومًا.',
        ]));
    }

    public function upgradeRequested(Subscription $sub, User $by): void
    {
        $sub->loadMissing('establishment', 'plan', 'requestedPlan');
        $this->toAdmins(new PlatformEvent($sub->establishment, 'طلب اشتراك من متجر', [
            'الباقة الحالية: '.$sub->plan->name.' ('.$sub->stateLabel().').',
            'الباقة المطلوبة: '.$sub->requestedPlan->name.'، '.(Subscription::CYCLES[$sub->requested_cycle] ?? $sub->requested_cycle).'.',
            'الطالب: '.$by->name.' ('.$by->email.').',
            'سجّل الدفعة من صفحة المتجر بعد تأكيد التحويل.',
        ]));
    }

    private function toAdmins(PlatformEvent $event): void
    {
        $admins = PlatformAdmin::query()->where('is_active', true)->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, $event);
        }
    }
}
