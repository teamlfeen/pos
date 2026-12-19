<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\OnlineOrder;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * محلات الهدايا والورد (TAS-2934، إضافة gifting). الإعداد في settings.gifting:
 * windows نوافذ التسليم [{from, to}]، وlead_hours مدة التجهيز، وdays_ahead أيام الحجز المسبق، وclosed_days أيام الأسبوع المغلقة (0 = الأحد)،
 * وcapacity أقصى طلبات للنافذة (null = بلا حد)، وrequired موعد التسليم إجباري لطلب الهدية، وcards قوالب بطاقة الإهداء المتاحة للعميل،
 * وanonymous يسمح بإخفاء اسم المرسل، وphoto صورة التسليم تظهر للمرسل، وoccasions المناسبات [{key, name, name_en, from MM-DD, to MM-DD, category_id, card}].
 * الموعد على الطلب في deliver_on وdeliver_window، وباقي بيانات الهدية في online_orders.gift.
 */
class Gifting
{
    /** أنشطة دليل الأنشطة التي تبدأ بالإضافة مفعّلة */
    public const KINDS = ['flowers', 'toys_gifts'];

    /** قوالب بطاقة الإهداء (الطباعة في gifting/card) */
    public const CARDS = [
        'classic' => ['كلاسيكية', 'Classic'],
        'floral' => ['زهور', 'Floral'],
        'minimal' => ['بسيطة', 'Minimal'],
        'congrats' => ['تهنئة', 'Congratulations'],
        'love' => ['محبة', 'With love'],
        'baby' => ['مولود جديد', 'New baby'],
    ];

    public const DEFAULT_WINDOWS = [['from' => '10:00', 'to' => '13:00'], ['from' => '13:00', 'to' => '16:00'], ['from' => '16:00', 'to' => '19:00'], ['from' => '19:00', 'to' => '22:00']];

    /** مناسبات البداية: فترات تقريبية يعدّلها التاجر (المواليد طوال العام) */
    public const DEFAULT_OCCASIONS = [
        ['key' => 'founding', 'name' => 'يوم التأسيس', 'name_en' => 'Founding Day', 'from' => '02-15', 'to' => '02-22', 'card' => 'classic'],
        ['key' => 'mothers', 'name' => 'عيد الأم', 'name_en' => "Mother's Day", 'from' => '03-10', 'to' => '03-21', 'card' => 'floral'],
        ['key' => 'graduation', 'name' => 'التخرج', 'name_en' => 'Graduation', 'from' => '05-20', 'to' => '06-30', 'card' => 'congrats'],
        ['key' => 'national', 'name' => 'اليوم الوطني', 'name_en' => 'National Day', 'from' => '09-15', 'to' => '09-23', 'card' => 'classic'],
        ['key' => 'newborn', 'name' => 'المواليد', 'name_en' => 'New baby', 'from' => null, 'to' => null, 'card' => 'baby'],
    ];

    /** تصنيفات البداية لنشاط الزهور والهدايا */
    public const STARTER_CATEGORIES = ['باقات', 'تنسيقات', 'صناديق هدايا', 'نباتات', 'مناسبات'];

    /** مجموعتا الإضافات الجاهزتان عند التسجيل: [الاسم، الاسم الإنجليزي، أقل، أكثر، [[الخيار، الإنجليزي، السعر، افتراضي]]] */
    public const STARTER_MODIFIERS = [
        ['التغليف', 'Wrapping', 1, 1, [['ورق كرافت', 'Kraft paper', 0, true], ['شفاف', 'Clear', 0, false], ['فاخر بشريطة', 'Premium with ribbon', 15, false]]],
        ['أضف لهديتك', 'Add to your gift', 0, null, [['شوكولاتة', 'Chocolate', 35, false], ['بالون', 'Balloon', 25, false], ['عطر صغير', 'Mini perfume', 60, false], ['دبدوب', 'Teddy bear', 45, false]]],
    ];

    public const LIMITS = ['windows' => 8, 'occasions' => 20];

    /** مفعّلة صراحة، أو منشأة قديمة (الإضافات null = الكل) نشاطها زهور وهدايا: لا تظهر مواعيد التسليم في كل متجر قديم */
    public static function on(?Establishment $est): bool
    {
        return $est !== null && Addons::on($est, 'gifting')
            && ($est->addons !== null || self::isGiftKind($est));
    }

    /** الأنشطة التي تبدأ بالإضافة، أو منشأة فيها نشاط زهور وهدايا فعّال */
    public static function isGiftKind(?Establishment $est): bool
    {
        return $est && (in_array($est->business_kind, self::KINDS, true)
            || Activity::where('establishment_id', $est->id)->where('is_active', true)->whereIn('kind', self::KINDS)->exists());
    }

    /**
     * @return array{windows: list<array{from:string,to:string}>, lead_hours:int, days_ahead:int, closed_days:list<int>, capacity:?int, required:bool, cards:list<string>, anonymous:bool, photo:bool, occasions:list<array>}
     */
    public static function settings(?Establishment $est): array
    {
        $s = $est?->settings['gifting'] ?? [];
        $cards = array_values(array_intersect(array_keys(self::CARDS), (array) ($s['cards'] ?? array_keys(self::CARDS))));

        return [
            'windows' => self::cleanWindows($s['windows'] ?? self::DEFAULT_WINDOWS),
            'lead_hours' => max(0, min(72, (int) ($s['lead_hours'] ?? 3))),
            'days_ahead' => max(1, min(90, (int) ($s['days_ahead'] ?? 14))),
            'closed_days' => array_values(array_unique(array_filter(array_map('intval', (array) ($s['closed_days'] ?? [])), fn ($d) => $d >= 0 && $d <= 6))),
            'capacity' => isset($s['capacity']) && (int) $s['capacity'] > 0 ? min(500, (int) $s['capacity']) : null,
            'required' => (bool) ($s['required'] ?? true),
            'cards' => $cards ?: ['classic'],
            'anonymous' => (bool) ($s['anonymous'] ?? true),
            'photo' => (bool) ($s['photo'] ?? true),
            'occasions' => self::cleanOccasions($s['occasions'] ?? self::DEFAULT_OCCASIONS),
        ];
    }

    /** نوافذ صحيحة بالترتيب: HH:MM والنهاية بعد البداية، بلا تكرار */
    public static function cleanWindows(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, 0, self::LIMITS['windows']) as $w) {
            $from = self::hm($w['from'] ?? null);
            $to = self::hm($w['to'] ?? null);
            if ($from && $to && $to > $from) {
                $out[$from.'-'.$to] = ['from' => $from, 'to' => $to];
            }
        }
        ksort($out);

        return array_values($out);
    }

    public static function cleanOccasions(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, 0, self::LIMITS['occasions']) as $i => $o) {
            $name = mb_substr(trim(strip_tags((string) ($o['name'] ?? ''))), 0, 60);
            if ($name === '') {
                continue;
            }
            $from = self::md($o['from'] ?? null);
            $to = self::md($o['to'] ?? null);
            $key = preg_match('/^[a-z0-9_]{1,30}$/', (string) ($o['key'] ?? '')) ? $o['key'] : 'o'.($i + 1);
            while (isset($out[$key])) {
                $key .= '_'.($i + 1);
            }
            $out[$key] = [
                'key' => $key, 'name' => $name,
                'name_en' => mb_substr(trim(strip_tags((string) ($o['name_en'] ?? ''))), 0, 60) ?: null,
                // فترة بنصفها فقط لا معنى لها: إما فترة كاملة أو طوال العام
                'from' => $from && $to ? $from : null, 'to' => $from && $to ? $to : null,
                'category_id' => (int) ($o['category_id'] ?? 0) ?: null,
                'card' => isset(self::CARDS[$o['card'] ?? '']) ? $o['card'] : null,
                'hidden' => ! empty($o['hidden']),
            ];
        }

        return array_values($out);
    }

    /** المناسبات الظاهرة اليوم: فترتها تشمل التاريخ (والفترة قد تعبر نهاية السنة) أو طوال العام */
    public static function activeOccasions(?Establishment $est, ?CarbonImmutable $today = null): array
    {
        $md = ($today ?? CarbonImmutable::now())->format('m-d');

        return array_values(array_filter(self::settings($est)['occasions'], function ($o) use ($md) {
            if ($o['hidden']) {
                return false;
            }
            if (! $o['from']) {
                return true;
            }

            return $o['from'] <= $o['to'] ? $md >= $o['from'] && $md <= $o['to'] : $md >= $o['from'] || $md <= $o['to'];
        }));
    }

    public static function occasion(?Establishment $est, string $key): ?array
    {
        return collect(self::settings($est)['occasions'])->firstWhere('key', $key);
    }

    public static function occasionName(array $o): string
    {
        return app()->getLocale() === 'en' && $o['name_en'] ? $o['name_en'] : __($o['name']);
    }

    public static function cardLabel(string $key): string
    {
        $c = self::CARDS[$key] ?? self::CARDS['classic'];

        return app()->getLocale() === 'en' ? $c[1] : $c[0];
    }

    public static function windowLabel(?string $key): string
    {
        if (! $key || ! str_contains($key, '-')) {
            return '';
        }
        [$from, $to] = explode('-', $key, 2);

        return self::clock($from).' – '.self::clock($to);
    }

    /** اليوم، أو غدًا، أو اسم اليوم وحده (والتاريخ يُكتب تحته) */
    public static function dayName(mixed $date): string
    {
        $d = CarbonImmutable::parse($date)->startOfDay()->locale(app()->getLocale());

        return match ((int) CarbonImmutable::today()->diffInDays($d, false)) {
            0 => __('اليوم'),
            1 => __('غدًا'),
            default => $d->translatedFormat('l'),
        };
    }

    /** اليوم، أو غدًا، أو «الخميس 4 ديسمبر» */
    public static function dayLabel(mixed $date): string
    {
        $d = CarbonImmutable::parse($date)->startOfDay()->locale(app()->getLocale());
        $diff = (int) CarbonImmutable::today()->diffInDays($d, false);

        return match ($diff) {
            0 => __('اليوم'),
            1 => __('غدًا'),
            default => $d->translatedFormat('l j F'),
        };
    }

    /** 13:00 → «1:00 م» */
    public static function clock(string $hm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        $pm = $h >= 12;
        $h12 = $h % 12 ?: 12;

        return $h12.':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT).' '.($pm ? __('م') : __('ص'));
    }

    /**
     * الأيام والنوافذ المتاحة للحجز من الآن: لكل يوم التاريخ ونوافذه بالمتبقي من السعة.
     * النافذة متاحة حين يبقى منها ساعة على الأقل بعد مدة التجهيز.
     *
     * @return list<array{date:string, windows: list<array{key:string, label:string, left:?int, ok:bool}>}>
     */
    public static function calendar(Establishment $est, int $storeId, ?CarbonImmutable $now = null): array
    {
        $s = self::settings($est);
        $now ??= CarbonImmutable::now();
        $earliest = $now->addHours($s['lead_hours']);
        $last = $now->startOfDay()->addDays($s['days_ahead']);
        $taken = $s['capacity'] ? self::taken($storeId, $now->toDateString(), $last->toDateString()) : [];
        $days = [];
        for ($d = $now->startOfDay(); $d <= $last; $d = $d->addDay()) {
            if (in_array($d->dayOfWeek, $s['closed_days'], true)) {
                continue;
            }
            $windows = [];
            foreach ($s['windows'] as $w) {
                $key = $w['from'].'-'.$w['to'];
                $end = $d->setTimeFromTimeString($w['to']);
                $left = $s['capacity'] ? max(0, $s['capacity'] - ($taken[$d->toDateString()][$key] ?? 0)) : null;
                $ok = $earliest->diffInMinutes($end, false) >= 60 && ($left === null || $left > 0);
                $windows[] = ['key' => $key, 'label' => self::windowLabel($key), 'left' => $left, 'ok' => $ok];
            }
            if (collect($windows)->contains('ok', true)) {
                $days[] = ['date' => $d->toDateString(), 'windows' => $windows];
            }
        }

        return $days;
    }

    /** يتحقق من موعد التسليم المطلوب ويعيده [التاريخ، النافذة]، أو [null, null] لطلب بلا موعد */
    public static function slot(Establishment $est, int $storeId, ?string $date, ?string $window, bool $gift): array
    {
        $s = self::settings($est);
        if (blank($date) && blank($window)) {
            if ($gift && $s['required'] && $s['windows']) {
                throw ValidationException::withMessages(['gift.date' => __('اختر يوم التسليم ووقته.')]);
            }

            return [null, null];
        }
        $day = collect(self::calendar($est, $storeId))->firstWhere('date', (string) $date);
        $w = $day ? collect($day['windows'])->firstWhere('key', (string) $window) : null;
        if (! $w || ! $w['ok']) {
            throw ValidationException::withMessages(['gift.window' => __('موعد التسليم المختار لم يعد متاحًا. اختر موعدًا آخر.')]);
        }

        return [$day['date'], $w['key']];
    }

    /** عدد الطلبات المحجوزة لكل يوم ونافذة (غير الملغاة) */
    public static function taken(int $storeId, string $from, string $to): array
    {
        $out = [];
        OnlineOrder::where('online_store_id', $storeId)->whereBetween('deliver_on', [$from, $to])->whereNotNull('deliver_window')
            ->where('status', '!=', 'cancelled')
            ->selectRaw('deliver_on, deliver_window, COUNT(*) AS n')->groupBy('deliver_on', 'deliver_window')->toBase()->get()
            ->each(function ($r) use (&$out) {
                $out[substr((string) $r->deliver_on, 0, 10)][$r->deliver_window] = (int) $r->n;
            });

        return $out;
    }

    private static function hm(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($v)) ? trim($v) : null;
    }

    private static function md(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{2})-(\d{2})$/', trim($v), $m)) {
            return null;
        }

        return checkdate((int) $m[1], (int) $m[2], 2024) ? trim($v) : null;
    }
}
