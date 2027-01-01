<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SubscriptionEnding;
use App\Notifications\TrialEnded;
use Illuminate\Support\Facades\Notification;

/** تنبيهات المنصة: انتهاء التجربة/الاشتراك للمالك، وأحداث المتاجر للمشرفين */
class Reminders
{
    /** قبل كم يوم من الانتهاء يُنبَّه المالك */
    public const DAYS_BEFORE = 3;

    /**
     * التجربة المجانية قصيرة (3 أيام من التسجيل، TAS-3386)، فلا تذكير عند التسجيل. والأمر يعمل مرة يوميًا (09:00)،
     * فنافذة يومين تضمن وصول التذكير الأول قبل النهاية بيوم كامل على الأقل (TAS-3778)، ثم تذكير أخير في الـ 24 ساعة الأخيرة.
     */
    public const TRIAL_DAYS_BEFORE = 2;

    /** @var list<int> اشتراكات وصلها التذكير الأول في هذه الجولة */
    private array $justReminded = [];

    /**
     * تنبيه واحد لكل تاريخ انتهاء (reminded_for)، فالتجديد يفتح تنبيهًا للفترة الجديدة.
     *
     * @return int عدد الاشتراكات التي أُرسل عنها تنبيه
     */
    public function expiring(): int
    {
        $now = now();
        $until = $now->copy()->addDays(self::DAYS_BEFORE);
        $trialUntil = $now->copy()->addDays(self::TRIAL_DAYS_BEFORE);
        $count = 0;

        Subscription::query()
            ->with('establishment', 'plan')
            ->where(fn ($q) => $q
                ->where(fn ($t) => $t->where('status', 'trial')->where('trial_ends_at', '>', $now)->where('trial_ends_at', '<=', $trialUntil))
                ->orWhere(fn ($p) => $p->where('status', 'pending')->where('pay_by', '>', $now)->where('pay_by', '<=', $until))
                ->orWhere(fn ($a) => $a->where('status', 'active')->whereNull('cancel_requested_at')->where('ends_at', '>', $now)->where('ends_at', '<=', $until)))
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
                $this->justReminded[] = $sub->id;
                $sub->forceFill(['reminded_for' => $end])->save();
            });

        return $count + $this->trialsLastCall() + $this->trialsEnded();
    }

    /** يوم نهاية التجربة (TAS-3778): تذكير أخير بالساعة لمن وصله التذكير الأول، فلا يفاجأ المالك بتوقف الدخول */
    private function trialsLastCall(): int
    {
        $count = 0;
        Subscription::query()->with('establishment', 'plan')->where('status', 'trial')
            ->where('trial_ends_at', '>', now())->where('trial_ends_at', '<=', now()->addDay())
            ->orderBy('id')
            ->each(function (Subscription $sub) use (&$count) {
                $end = $sub->trial_ends_at;
                if ($sub->last_call_for?->equalTo($end)) {
                    return;
                }
                // التذكير الأول وصل في هذه الجولة نفسها: لا رسالتان معًا
                if ($sub->reminded_for?->equalTo($end) && ! in_array($sub->id, $this->justReminded, true)) {
                    $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                    if ($owners->isNotEmpty() && $sub->establishment) {
                        Notification::send($owners, new SubscriptionEnding($sub, lastCall: true));
                        $count++;
                    }
                }
                $sub->forceFill(['last_call_for' => $end])->save();
            });

        return $count;
    }

    /**
     * انتهت التجربة المجانية ولم يُدفع الاشتراك: إشعار واحد للمالك يطلب الدفع (TAS-3386).
     * يقتصر على ما انتهى خلال آخر أسبوع، فلا يصل إشعار متأخر عن تجربة قديمة.
     */
    private function trialsEnded(): int
    {
        $count = 0;
        Subscription::query()->with('establishment', 'plan')->where('status', 'trial')
            ->where('trial_ends_at', '<=', now())->where('trial_ends_at', '>', now()->subWeek())
            ->orderBy('id')
            ->each(function (Subscription $sub) use (&$count) {
                if ($sub->ended_notified_for && $sub->ended_notified_for->equalTo($sub->trial_ends_at)) {
                    return;
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                if ($owners->isNotEmpty() && $sub->establishment) {
                    Notification::send($owners, new TrialEnded($sub));
                    $count++;
                }
                $sub->forceFill(['ended_notified_for' => $sub->trial_ends_at])->save();
            });

        return $count;
    }

    public function newStore(Establishment $store, User $owner, string $planName): void
    {
        $this->toAdmins(new PlatformEvent($store, 'متجر جديد سجّل في المنصة', [
            'المتجر: '.$store->name.(isset($store->address['city']) ? ' — '.$store->address['city'] : ''),
            'المالك: '.$owner->name.' ('.$owner->email.($owner->phone ? '، '.$owner->phone : '').')',
            ...($store->subscription?->status === 'trial'
                ? ['الاشتراك: '.$planName.'، بتجربة مجانية حتى '.$store->subscription->trial_ends_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i').'، ثم يدفع المالك ليستمر الدخول.']
                : ['الاشتراك: '.$planName.'، وينتظر الدفع الأول خلال '.config('platform.payment_days').' أيام.', 'سجّل الدفعة من صفحة المتجر بعد تأكيد التحويل.']),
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

    public function cancellationRequested(Subscription $sub, User $by): void
    {
        $sub->loadMissing('establishment', 'plan');
        $this->toAdmins(new PlatformEvent($sub->establishment, $sub->cancel_refund ? 'طلب إلغاء واسترداد (ضمان)' : 'طلب إلغاء اشتراك', [
            'السبب: '.$sub->cancel_reason,
            $sub->cancel_refund
                ? 'المبلغ المستحق: '.number_format($sub->paidTotal(), 2).' ريال، يُحوَّل خلال '.config('platform.refund_days').' يوم عمل، ثم يُسجَّل الاسترداد من صفحة المتجر.'
                : 'خارج مدة الضمان: يبقى الاشتراك حتى نهاية الفترة المدفوعة ثم يتوقف.',
            'الطالب: '.$by->name.' ('.$by->email.').',
        ]));
    }

    private function toAdmins(PlatformEvent $event): void
    {
        $admins = AdminAccess::recipients('stores'); // القسم المعني (TAS-3177)
        if ($admins->isNotEmpty()) {
            Notification::send($admins, $event);
        }
    }
}
