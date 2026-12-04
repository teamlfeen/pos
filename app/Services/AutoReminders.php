<?php

namespace App\Services;

use App\Models\CustomerReminder;
use App\Models\Establishment;
use App\Models\RentalContract;
use App\Support\Addons;
use Carbon\CarbonInterface;

/**
 * التذكير الآلي للعملاء (TAS-2883): قبل موعد استلام المؤجَّر أو إرجاعه بمدة يحددها التاجر، برسالة نصية أو اتصال آلي،
 * من رصيد الرسائل. المكالمة التي لا تتم تُعاد بعد 30 دقيقة حتى عدد المحاولات، وما منعه نفاد الرصيد يُعاد كل ساعة حتى الموعد.
 * الإعداد في establishments.settings.auto_reminders.
 */
class AutoReminders
{
    /** القاعدة => [التسمية، وصف التوقيت] */
    public const RULES = [
        'rental_pickup' => ['تذكير باستلام المؤجَّر', 'قبل موعد الاستلام'],
        'rental_return' => ['تذكير بإرجاع المؤجَّر', 'قبل موعد الإرجاع'],
    ];

    public const HOURS = [2, 6, 12, 24, 48];

    public const RETRY_MINUTES = 30;

    public static function settings(Establishment $est): array
    {
        $saved = (array) ($est->settings['auto_reminders'] ?? []);

        return collect(self::RULES)->mapWithKeys(fn ($r, $key) => [$key => [
            'on' => (bool) ($saved[$key]['on'] ?? false),
            'channel' => in_array($saved[$key]['channel'] ?? null, ['sms', 'call'], true) ? $saved[$key]['channel'] : 'sms',
            'hours' => in_array((int) ($saved[$key]['hours'] ?? 0), self::HOURS, true) ? (int) $saved[$key]['hours'] : 24,
            'attempts' => max(1, min(3, (int) ($saved[$key]['attempts'] ?? 2))),
        ]])->all();
    }

    public static function save(Establishment $est, array $rules): void
    {
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['auto_reminders' => $rules])])->save();
    }

    /** موعد الحدث الذي يُذكَّر به */
    public static function eventAt(string $rule, RentalContract $c): CarbonInterface
    {
        return $rule === 'rental_pickup' ? $c->starts_at : $c->ends_at;
    }

    /** يرسل ما حان وقته ويعيد المحاولات. يرجع عدد ما أُرسل */
    public static function run(): int
    {
        $sent = 0;
        $max = max(self::HOURS);
        foreach (['rental_pickup' => ['reserved', 'starts_at'], 'rental_return' => ['active', 'ends_at']] as $rule => [$status, $col]) {
            RentalContract::query()->with('establishment', 'party', 'branch')->where('status', $status)
                ->whereBetween($col, [now(), now()->addHours($max)])
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('customer_reminders')->where('customer_reminders.rule', $rule)->whereColumn('customer_reminders.subject_id', 'rental_contracts.id'))
                ->orderBy('id')->chunkById(200, function ($contracts) use ($rule, $col, &$sent) {
                    foreach ($contracts as $c) {
                        $set = self::settings($c->establishment)[$rule];
                        if (! $set['on'] || ! Addons::on($c->establishment, 'rental') || $c->{$col}->gt(now()->addHours($set['hours']))) {
                            continue;
                        }
                        $r = CustomerReminder::query()->firstOrCreate(['rule' => $rule, 'subject_id' => $c->id], ['establishment_id' => $c->establishment_id, 'channel' => $set['channel']]);
                        $sent += (int) ($r->wasRecentlyCreated && self::attempt($r, $c, $set));
                    }
                });
        }

        // المحاولات التالية لما لم يتم
        CustomerReminder::query()->where('status', 'pending')->where('next_at', '<=', now())->orderBy('id')->limit(500)->get()
            ->each(function (CustomerReminder $r) use (&$sent) {
                $c = RentalContract::query()->with('establishment', 'party', 'branch')->find($r->subject_id);
                $live = $c && $c->status === ($r->rule === 'rental_pickup' ? 'reserved' : 'active') && self::eventAt($r->rule, $c)->isFuture();
                if (! $live) {
                    $r->update(['status' => 'expired', 'next_at' => null]);

                    return;
                }
                $sent += (int) self::attempt($r, $c, self::settings($c->establishment)[$r->rule]);
            });

        return $sent;
    }

    private static function attempt(CustomerReminder $r, RentalContract $c, array $set): bool
    {
        $phone = OnlineOrderService::phone((string) $c->party?->phone);
        if (! $phone) {
            $r->update(['status' => 'failed', 'last_reason' => 'no_phone', 'next_at' => null]);

            return false;
        }
        $kind = $r->rule;
        $ok = Outbox::send($c->establishment, $phone, self::text($r->rule, $c, $r->channel), $kind, $r->channel);
        $reason = $ok ? null : Outbox::$lastReason;
        if ($ok) {
            $r->update(['status' => 'sent', 'attempts' => $r->attempts + 1, 'sent_at' => now(), 'next_at' => null, 'last_reason' => null]);
        } elseif ($reason === 'no_balance') {
            // نفاد الرصيد لا يُحسب محاولة: يُعاد كل ساعة حتى يُشحن أو يفوت الموعد
            $r->update(['last_reason' => $reason, 'next_at' => now()->addHour()]);
        } else {
            $tries = $r->attempts + 1;
            $r->update(['attempts' => $tries, 'last_reason' => $reason ?? 'send_failed',
                'status' => $tries >= ($r->channel === 'call' ? $set['attempts'] : 1) ? 'failed' : 'pending', 'next_at' => now()->addMinutes(self::RETRY_MINUTES)]);
        }

        return $ok;
    }

    /** نص الرسالة أو المكالمة بلغة العربية الفصحى، بالموعد بتوقيت المنشأة */
    public static function text(string $rule, RentalContract $c, string $channel): string
    {
        $at = self::eventAt($rule, $c)->copy()->timezone(config('app.display_timezone'));
        $store = $c->branch?->name ? $c->establishment->name.' — '.$c->branch->name : $c->establishment->name;
        $args = ['store' => $store, 'number' => $c->number, 'date' => $at->format('Y-m-d'), 'time' => $at->format('H:i')];

        return $rule === 'rental_pickup'
            ? __('تذكير من :store: موعد استلام حجزك رقم :number يوم :date الساعة :time.', $args)
            : __('تذكير من :store: موعد إرجاع المعدات المؤجرة بعقد رقم :number يوم :date الساعة :time. الإرجاع في الموعد يجنبك رسوم التأخير.', $args);
    }
}
