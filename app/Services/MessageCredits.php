<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\MessageBalance;
use App\Models\MessageCreditMove;
use App\Models\MessageLog;
use App\Models\OnlinePayment;
use App\Models\PlatformSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * رصيد رسائل المنشأة وأسعارها (TAS-2883). الرصيد بالريال، وتُخصم منه الرسائل الثانوية بسعر قناتها،
 * وتُشحن بباقات من لوحة التاجر (الدفع الإلكتروني للمنصة) أو تمنحها المنصة. الإعداد في platform_settings.messaging.
 */
class MessageCredits
{
    public const CHANNELS = ['sms' => 'رسالة نصية', 'whatsapp' => 'واتساب', 'call' => 'اتصال آلي'];

    public const DEFAULTS = [
        // سعر الرسالة على المنشأة، وتكلفتها على المنصة لدى المزوّد (للتقرير)
        'price' => ['sms' => 0.08, 'whatsapp' => 0.06, 'call' => 0.30],
        'cost' => ['sms' => 0.045, 'whatsapp' => 0.035, 'call' => 0.18],
        'basic_daily' => 300, // للاشتراك القديم بالباقة
        // الرسائل الأساسية على المنصة للاشتراك بالخدمات (TAS-3498): حد يومي وشهري حسب عدد الخدمات، ويزيد لكل فرع إضافي
        'basic_tiers' => [['daily' => 20, 'monthly' => 300], ['daily' => 40, 'monthly' => 600], ['daily' => 60, 'monthly' => 1000]],
        'basic_branch' => ['daily' => 10, 'monthly' => 100],
        // حد الرقم الواحد من الرسائل الأساسية في الساعة (حماية من الإساءة، فوق حد المنشأة)
        'phone_hourly' => 5,
        'low_alert' => 10,
        'welcome' => 10, // رصيد ترحيبي لكل متجر جديد
        'packs' => [['amount' => 50, 'bonus' => 0], ['amount' => 100, 'bonus' => 0], ['amount' => 250, 'bonus' => 5], ['amount' => 500, 'bonus' => 10]],
        // مبلغ يختاره التاجر بجانب الباقات (TAS-3143)
        'custom_min' => 10,
        'custom_max' => 5000,
    ];

    /** @return array{price: array<string,float>, cost: array<string,float>, basic_daily: int, basic_tiers: list<array{daily:int,monthly:int}>, basic_branch: array{daily:int,monthly:int}, phone_hourly: int, low_alert: float, welcome: float, packs: list<array{amount: float, bonus: float}>, custom_min: float, custom_max: float} */
    public static function settings(): array
    {
        $s = PlatformSetting::get('messaging') + self::DEFAULTS;
        $s['price'] = array_map('floatval', ((array) $s['price']) + self::DEFAULTS['price']);
        $s['cost'] = array_map('floatval', ((array) $s['cost']) + self::DEFAULTS['cost']);
        $s['basic_daily'] = (int) $s['basic_daily'];
        $s['basic_tiers'] = array_values(array_map(fn ($t) => ['daily' => (int) $t['daily'], 'monthly' => (int) $t['monthly']], (array) $s['basic_tiers'])) ?: self::DEFAULTS['basic_tiers'];
        $s['basic_branch'] = array_map('intval', ((array) $s['basic_branch']) + self::DEFAULTS['basic_branch']);
        $s['phone_hourly'] = (int) $s['phone_hourly'];
        $s['low_alert'] = (float) $s['low_alert'];
        $s['welcome'] = (float) $s['welcome'];
        $s['packs'] = array_values(array_map(fn ($p) => ['amount' => (float) $p['amount'], 'bonus' => (float) ($p['bonus'] ?? 0)], (array) $s['packs']));
        $s['custom_min'] = (float) $s['custom_min'];
        $s['custom_max'] = max($s['custom_min'], (float) $s['custom_max']);

        return $s;
    }

    public static function price(string $channel = 'sms'): float
    {
        return self::settings()['price'][$channel] ?? 0.0;
    }

    public static function balance(Establishment|int $est): float
    {
        return (float) (MessageBalance::query()->where('establishment_id', self::id($est))->value('balance') ?? 0);
    }

    /** حد التنبيه: ما ضبطه التاجر، وإلا حد المنصة */
    public static function lowAlert(Establishment|int $est): float
    {
        $own = MessageBalance::query()->where('establishment_id', self::id($est))->value('low_alert');

        return $own !== null ? (float) $own : self::settings()['low_alert'];
    }

    public static function isLow(Establishment|int $est): bool
    {
        return self::balance($est) < max(self::lowAlert($est), self::price());
    }

    /** الرصيد الذي تضيفه الباقة (المبلغ ومكافأته) */
    /** شحن بمبلغ حر: رصيده الإضافي نسبة أكبر باقة لا يزيد مبلغها عليه (250 → 5%)، وبلا إضافة تحت أصغر باقة بها */
    public static function customPack(float $amount): array
    {
        $bonus = collect(self::settings()['packs'])->filter(fn ($p) => $p['amount'] <= $amount + 0.0001)->max('bonus') ?? 0;

        return ['amount' => round($amount, 2), 'bonus' => (float) $bonus, 'custom' => true];
    }

    /** مبلغ للعرض بلا كسور صفرية (10 لا 10.00) */
    public static function money(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    public static function packCredits(array $pack): float
    {
        return round($pack['amount'] * (1 + $pack['bonus'] / 100), 3);
    }

    /** يخصم ثمن رسالة إن كفى الرصيد (بقفل الصف كي لا يتجاوزه إرسالان معًا) */
    public static function charge(int $estId, float $amount): bool
    {
        return DB::transaction(function () use ($estId, $amount) {
            $row = self::row($estId);
            if ((float) $row->balance + 0.0005 < $amount) {
                return false;
            }
            $row->update(['balance' => round((float) $row->balance - $amount, 3)]);

            return true;
        });
    }

    /** يعيد ثمن رسالة لم تُرسل */
    public static function refund(int $estId, float $amount): void
    {
        DB::transaction(fn () => tap(self::row($estId), fn ($row) => $row->update(['balance' => round((float) $row->balance + $amount, 3)])));
    }

    /** إضافة إلى الرصيد أو خصم منه مع سجل الحركة: الشحن المدفوع، أو منحة المنصة، أو تعديلها */
    public static function move(Establishment|int $est, string $type, float $amount, ?string $note = null, ?string $by = null, ?OnlinePayment $payment = null): MessageCreditMove
    {
        $estId = self::id($est);

        return DB::transaction(function () use ($estId, $type, $amount, $note, $by, $payment) {
            $row = self::row($estId);
            $after = round(max(0, (float) $row->balance + $amount), 3);
            $row->update(['balance' => $after]);

            return MessageCreditMove::create([
                'establishment_id' => $estId, 'type' => $type, 'amount' => round($amount, 3), 'balance_after' => $after,
                'online_payment_id' => $payment?->id, 'note' => $note, 'by_name' => $by, 'created_at' => now(),
            ]);
        });
    }

    /** ملخص الاستهلاك لفترة: لكل نوع عدد المرسل والمحجوب والتكلفة */
    public static function usage(Establishment|int $est, CarbonInterface $from, CarbonInterface $to): array
    {
        return MessageLog::query()->where('establishment_id', self::id($est))->whereBetween('created_at', [$from, $to])
            ->selectRaw("kind, SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_count, SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) AS blocked_count, SUM(cost) AS total_cost")
            ->groupBy('kind')->reorder()->get()
            ->mapWithKeys(fn ($r) => [$r->kind => ['sent' => (int) $r->sent_count, 'blocked' => (int) $r->blocked_count, 'cost' => (float) $r->total_cost]])->all();
    }

    /** الرسائل الأساسية المجانية المرسلة اليوم (بتوقيت العرض) */
    public static function basicToday(int $estId): int
    {
        return MessageLog::query()->where('establishment_id', $estId)->where('tier', 'basic')->where('status', 'sent')->where('cost', 0)
            ->where('created_at', '>=', now(config('app.display_timezone'))->startOfDay()->timezone(config('app.timezone')))->count(); // created_at بتوقيت التطبيق
    }

    /**
     * حد الرسائل الأساسية المجانية للمنشأة (TAS-3498): بعدد خدمات اشتراكها (أعلى درجة إن زادت) وفروعها الإضافية،
     * والشهري null للاشتراك القديم بالباقة (يبقى له الحد اليومي العام).
     *
     * @return array{daily: int, monthly: ?int}
     */
    public static function basicLimits(int $estId): array
    {
        $s = self::settings();
        $services = \App\Models\Subscription::query()->where('establishment_id', $estId)->value('services');
        $services = is_string($services) ? json_decode($services, true) : $services;
        if (! $services) {
            return ['daily' => $s['basic_daily'], 'monthly' => null];
        }
        $tier = $s['basic_tiers'][min(count($services), count($s['basic_tiers'])) - 1];
        $extra = max(0, DB::table('branches')->where('establishment_id', $estId)->whereNull('deleted_at')->count() - 1);

        return ['daily' => $tier['daily'] + $extra * $s['basic_branch']['daily'], 'monthly' => $tier['monthly'] + $extra * $s['basic_branch']['monthly']];
    }

    /** الرسائل الأساسية المجانية المرسلة هذا الشهر (بتوقيت العرض) */
    public static function basicMonth(int $estId): int
    {
        return MessageLog::query()->where('establishment_id', $estId)->where('tier', 'basic')->where('status', 'sent')->where('cost', 0)
            ->where('created_at', '>=', now(config('app.display_timezone'))->startOfMonth()->timezone(config('app.timezone')))->count();
    }

    /** هل الرسالة الأساسية التالية مجانية على المنصة (في الحد اليومي والشهري) */
    public static function basicFree(int $estId): bool
    {
        $l = self::basicLimits($estId);

        return self::basicToday($estId) < $l['daily'] && ($l['monthly'] === null || self::basicMonth($estId) < $l['monthly']);
    }

    /** هل بلغ الرقم حده من الرسائل الأساسية في الساعة الأخيرة */
    public static function phoneCapped(?int $estId, string $phone): bool
    {
        $max = self::settings()['phone_hourly'];

        return $max > 0 && MessageLog::query()->where('tier', 'basic')->where('status', 'sent')->where('phone', mb_substr($phone, 0, 20))
            ->when($estId, fn ($q) => $q->where('establishment_id', $estId))->where('created_at', '>=', now()->subHour())->count() >= $max;
    }

    private static function row(int $estId): MessageBalance
    {
        MessageBalance::query()->firstOrCreate(['establishment_id' => $estId]);

        return MessageBalance::query()->where('establishment_id', $estId)->lockForUpdate()->first();
    }

    private static function id(Establishment|int $est): int
    {
        return $est instanceof Establishment ? $est->id : $est;
    }
}
