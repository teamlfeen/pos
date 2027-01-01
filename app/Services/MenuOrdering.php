<?php

namespace App\Services;

use App\Http\Controllers\TableMenuController;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\TableRequest;
use App\Support\MapLink;
use App\Support\MenuDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الطلب من المنيو الإلكتروني (قائمة الفرع /m/{token}): التاجر يفعّل لكل فرع طرق الطلب بشروطها (branches.menu_ordering)،
 * والزبون يختار الطريقة أولًا ثم الأصناف. الطلب يُحفظ طلبًا معلّقًا (table_requests بنوعه وبيانات الزبون) ولا يصل المطبخ
 * قبل أن يؤكده الكاشير، لأنه غير مدفوع ومن رابط عام. التأكيد يفتح طلب مطعم بنوعه (والمحلي بطاولة يُضاف إلى طلبها).
 */
class MenuOrdering
{
    /** من يطلب من المنيو (TAS-3157): عميل سريع بالاسم والجوال، أو دخول بالجوال ورمز تحقق، أو يختار العميل */
    public const CUSTOMER_MODES = ['guest' => 'عميل سريع (الاسم والجوال)', 'login' => 'تسجيل دخول بالجوال', 'both' => 'الاثنان: يختار العميل'];

    /** الطرق بترتيب عرضها للزبون: من السيارة استلام ببيانات المركبة */
    public const METHODS = [
        'dine_in' => 'محلي داخل المطعم',
        'pickup' => 'استلام من المحل',
        'curbside' => 'استلام من السيارة',
        'delivery' => 'توصيل',
    ];

    /**
     * الطرق المتاحة للفرع بعناوينها (BUG-3291): الفرع السحابي بلا صالة فلا «محلي داخل المطعم»،
     * والاستلام فيه من نقطة الاستلام لا من محل.
     *
     * @return array<string, string>
     */
    public static function methods(?Branch $branch): array
    {
        // منيو التجزئة (TAS-2970): استلام من المحل أو توصيل فقط، بلا طرق المطعم
        if ($branch && ! RestaurantOrders::branchOn($branch) && BranchMenu::retail($branch)) {
            return array_intersect_key(self::METHODS, array_flip(self::RETAIL));
        }
        if (! $branch?->isCloud()) {
            return self::METHODS;
        }

        return ['pickup' => 'استلام من نقطة'] + array_diff_key(self::METHODS, array_flip(['dine_in', 'pickup']));
    }

    /** عنوان الطريقة كما يراه الفرع (مترجم) */
    public static function label(?Branch $branch, ?string $method): ?string
    {
        return $method === null ? null : __(self::methods($branch)[$method] ?? self::METHODS[$method] ?? $method);
    }

    /** عنوان طريقة طلب محفوظ: الاستلام من نقطة يُسمّى باسمه حتى في فرع له استلام من المحل (BUG-3559) */
    public static function requestLabel(TableRequest $r): ?string
    {
        return ! empty(($r->contact ?? [])['point']) && $r->service === 'pickup' ? __('استلام من نقطة') : self::label($r->branch, $r->service);
    }

    /** نوع طلب المطعم لكل طريقة */
    public const SERVICE = ['dine_in' => 'dine_in', 'pickup' => 'pickup', 'curbside' => 'pickup', 'delivery' => 'delivery'];

    /** خيارات الجلوس المحلي التي يتيحها التاجر */
    public const SEATING = ['families' => 'عوائل', 'individuals' => 'أفراد'];

    public const SESSIONS = ['open' => 'جلسة مكشوفة', 'private' => 'جلسة معزولة'];

    /** حقول الاستلام من السيارة وحالتها الافتراضية (مطلوب، أو اختياري، أو لا يظهر) */
    public const CAR_FIELDS = ['model' => 'required', 'color' => 'required', 'plate' => 'required', 'spot' => 'optional'];

    public const CAR_LABELS = ['model' => 'نوع السيارة', 'color' => 'اللون', 'plate' => 'رقم اللوحة', 'spot' => 'موقع الوقوف'];

    public const TIMING = ['now', 'scheduled', 'both'];

    public const SLOTS = [15, 30, 45, 60, 90, 120];

    public const MAX_ZONES = 10;

    /** أقصى طلبات معلّقة لجوال واحد في الفرع (يمنع الإغراق من رابط مكشوف) */
    public const MAX_PENDING = 3;

    public function __construct(private readonly TableRequests $requests) {}

    /**
     * إعدادات الفرع كاملة بقيمها الافتراضية (كل الطرق موقفة حتى يفعّلها التاجر).
     *
     * @return array<string, array{on: bool, minutes: int, fee?: float, min?: float, area?: ?string, schedule?: bool}>
     */
    public static function settings(Branch $branch): array
    {
        $s = (array) ($branch->menu_ordering ?? []);
        $get = fn (string $m, string $k, $def) => $s[$m][$k] ?? $def;
        // التوقيت: فوري أو مجدول أو كلاهما (الاستلام القديم «يختار الزبون الوقت» = كلاهما)
        $timing = fn (string $m, string $def) => in_array($t = $get($m, 'timing', $def), self::TIMING, true) ? $t : $def;
        $list = fn (string $m, string $k, array $all, array $def) => array_values(array_intersect($all, (array) $get($m, $k, $def)));
        $fields = [];
        foreach (self::CAR_FIELDS as $f => $req) {
            $v = $s['curbside']['fields'][$f] ?? $req;
            $fields[$f] = in_array($v, ['required', 'optional', 'off'], true) ? $v : $req;
        }

        // طرق الدفع المسموحة لكل طريقة (TAS-3389)، والافتراضي حسب وقت الدفع في المطعم
        // وبترتيب التاجر والدفع عند الاستلام آخرًا، وحدود المبلغ لكل وسيلة والوسيلة الافتراضية (TAS-3393)
        $pay = fn (string $m) => MenuPayments::ordered(isset($s[$m]['pay']) ? (array) $s[$m]['pay'] : MenuPayments::defaults($branch, $m));
        $out = [
            'dine_in' => [
                // السحابي بلا صالة فلا طلب محلي (BUG-3291)
                'on' => (bool) $get('dine_in', 'on', false) && ! $branch->isCloud(), 'minutes' => (int) $get('dine_in', 'minutes', 15), 'timing' => $timing('dine_in', 'now'),
                'seating' => $list('dine_in', 'seating', array_keys(self::SEATING), []), 'sessions' => $list('dine_in', 'sessions', array_keys(self::SESSIONS), []),
                'guests' => (bool) $get('dine_in', 'guests', true), 'max_guests' => max(1, min(50, (int) $get('dine_in', 'max_guests', 20))),
            ],
            'pickup' => ['on' => (bool) $get('pickup', 'on', false), 'minutes' => (int) $get('pickup', 'minutes', 20), 'timing' => $timing('pickup', $get('pickup', 'schedule', true) ? 'both' : 'now')],
            'curbside' => ['on' => (bool) $get('curbside', 'on', false), 'minutes' => (int) $get('curbside', 'minutes', 20), 'timing' => $timing('curbside', 'now'), 'fields' => $fields],
            'delivery' => [
                'on' => (bool) $get('delivery', 'on', false), 'minutes' => (int) $get('delivery', 'minutes', 45), 'timing' => $timing('delivery', 'now'),
                'fee' => (float) $get('delivery', 'fee', 0), 'min' => (float) $get('delivery', 'min', 0), 'area' => $get('delivery', 'area', null),
                'zones' => self::cleanZones((array) $get('delivery', 'zones', [])),
            ],
        ];
        foreach ($out as $m => $x) {
            $out[$m]['pay'] = $pay($m);
            $out[$m]['limits'] = MenuPayments::cleanLimits((array) ($s[$m]['limits'] ?? []));
            $out[$m]['pay_default'] = in_array($s[$m]['pay_default'] ?? null, $out[$m]['pay'], true) ? $s[$m]['pay_default'] : null;
        }

        return $out;
    }

    /** دخول العميل للطلب كما اختاره التاجر، والدخول بلا مزوّد رسائل يعود إلى العميل السريع */
    public static function customerMode(Branch $branch, bool $effective = true): string
    {
        $m = ($branch->menu_ordering ?? [])['customer'] ?? 'guest';
        $m = isset(self::CUSTOMER_MODES[$m]) ? $m : 'guest';

        return $effective && $m !== 'guest' && ! StoreCustomers::enabled() ? 'guest' : $m;
    }

    /** قبول طلبات المنيو (TAS-3935): auto = تُقبل فور وصولها (والمدفوع إلكترونيًا بعد تأكد الدفع) وتصل قسم التجهيز، والمجدول في موعد تحضيره؛ manual = بانتظار القبول من صفحة الطلبات */
    public const ACCEPT_MODES = ['manual' => 'يدويًا من صفحة الطلبات', 'auto' => 'تلقائيًا فور وصول الطلب'];

    public static function acceptMode(Branch $branch): string
    {
        return (($branch->menu_ordering ?? [])['accept'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
    }

    /** وحدات أقصى مدة للطلب المسبق وحد كل منها (TAS-3637): حتى سنة */
    public const AHEAD_UNITS = ['day' => 366, 'month' => 12, 'year' => 1];

    /** الأيام التي تُرسل مواعيدها مع المنيو، وما بعدها يُطلب بيومه من /m/{token}/slots */
    public const PRELOAD_DAYS = 7;

    /**
     * إعدادات الجدولة للفرع: طول النافذة، وأقصى مدة للطلب المسبق (ahead بوحدة unit: يوم أو شهر أو سنة؛ والقديم days بالأيام)،
     * والمهلة الدنيا، وسعة النافذة (0 = بلا حد)، والالتزام بساعات العمل
     */
    public static function schedule(Branch $branch): array
    {
        $s = (array) (($branch->menu_ordering ?? [])['schedule'] ?? []);
        $unit = isset(self::AHEAD_UNITS[$s['unit'] ?? '']) ? $s['unit'] : 'day';
        $ahead = (int) ($s['ahead'] ?? $s['days'] ?? 2);

        return [
            'slot' => in_array($v = (int) ($s['slot'] ?? 30), self::SLOTS, true) ? $v : 30,
            'ahead' => max($unit === 'day' ? 0 : 1, min(self::AHEAD_UNITS[$unit], $ahead)), 'unit' => $unit,
            'lead' => max(0, min(1440, (int) ($s['lead'] ?? 30))),
            'capacity' => max(0, min(500, (int) ($s['capacity'] ?? 0))),
            'hours' => (bool) ($s['hours'] ?? true),
            // مواعيد محددة (TAS-3639): fixed = أوقات يضعها التاجر بإقفال لكل منها، وslots = نوافذ متتالية
            'mode' => ($s['mode'] ?? 'slots') === 'fixed' ? 'fixed' : 'slots',
            'times' => self::cleanTimes((array) ($s['times'] ?? [])),
        ];
    }

    /** أقصى عدد للمواعيد المحددة */
    public const MAX_TIMES = 12;

    /**
     * المواعيد المحددة منظفة ومرتبة بالوقت: الوقت، والاسم، وآخر وقت للطلب عليه (cutoff في يوم الموعد أو اليوم السابق cutoff_day=1)،
     * والأيام (فارغ = كل الأيام، 0 الأحد)، والطرق (فارغ = كلها)، والسعة (0 = سعة الجدولة العامة).
     *
     * @return list<array{id: string, time: string, name: ?string, name_en: ?string, cutoff: ?string, cutoff_day: int, days: list<int>, methods: list<string>, capacity: int}>
     */
    public static function cleanTimes(array $times): array
    {
        $hm = fn ($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
        $out = [];
        foreach ($times as $t) {
            $t = (array) $t;
            if (! ($time = $hm($t['time'] ?? null))) {
                continue;
            }
            $out[$time] = [
                'id' => preg_match('/^[a-z0-9]{1,12}$/', (string) ($t['id'] ?? '')) ? $t['id'] : 't'.str_replace(':', '', $time),
                'time' => $time,
                'name' => Str::limit(trim((string) ($t['name'] ?? '')), 40, '') ?: null,
                'name_en' => Str::limit(trim((string) ($t['name_en'] ?? '')), 40, '') ?: null,
                'cutoff' => $hm($t['cutoff'] ?? null),
                'cutoff_day' => (int) ($t['cutoff_day'] ?? 0) === 1 ? 1 : 0,
                'days' => array_values(array_unique(array_map('intval', array_filter((array) ($t['days'] ?? []), fn ($d) => is_numeric($d) && $d >= 0 && $d <= 6)))),
                'methods' => array_values(array_intersect(array_keys(self::METHODS), (array) ($t['methods'] ?? []))),
                'capacity' => max(0, min(500, (int) ($t['capacity'] ?? 0))),
            ];
        }
        ksort($out);

        return array_slice(array_values($out), 0, self::MAX_TIMES);
    }

    /** اسم الموعد المحدد بلغة العرض */
    public static function timeName(array $t): ?string
    {
        return app()->getLocale() !== 'ar' && filled($t['name_en'] ?? null) ? $t['name_en'] : ($t['name'] ?? null);
    }

    /** آخر يوم يُقبل فيه موعد مجدول: اليوم + المدة (0 أيام = اليوم فقط) */
    public static function lastDay(Branch $branch, ?Carbon $now = null): Carbon
    {
        $sch = self::schedule($branch);
        $d = ($now ?? now())->copy()->tz(config('app.display_timezone'))->startOfDay();

        return match ($sch['unit']) {
            'month' => $d->addMonthsNoOverflow($sch['ahead']), 'year' => $d->addYearsNoOverflow($sch['ahead']), default => $d->addDays($sch['ahead']),
        };
    }

    /** نص المدة للعميل والتاجر: «3 أيام» أو «شهران» أو «سنة» */
    public static function aheadText(Branch $branch): string
    {
        $sch = self::schedule($branch);

        return $sch['ahead'] === 0 ? __('اليوم فقط') : trans_choice(self::AHEAD_TEXT[$sch['unit']], $sch['ahead'], ['count' => $sch['ahead']]);
    }

    private const AHEAD_TEXT = [
        'day' => '{1} يوم|{2} يومان|[3,10] :count أيام|[11,*] :count يومًا',
        'month' => '{1} شهر|{2} شهران|[3,10] :count أشهر|[11,*] :count شهرًا',
        'year' => '{1} سنة|[2,*] :count سنوات',
    ];

    /** أقصى عدد لنقاط الاستلام في الفرع (TAS-3234) */
    public const MAX_POINTS = 10;

    /**
     * نقاط الاستلام كما حُفظت (TAS-3234): menu_ordering.points، وإلا النقطة القديمة الوحيدة (point) ملفوفة بمعرّف ثابت.
     * menu_ordering.point يبقى مفتاح التشغيل العام (on) ونسخة من النقطة الأولى للتوافق (موقع المطبخ، ونافذة الفرع، والتطبيق).
     */
    public static function rawPoints(Branch $branch): array
    {
        $o = (array) ($branch->menu_ordering ?? []);
        if (isset($o['points']) && is_array($o['points'])) {
            return array_values(array_filter($o['points'], 'is_array'));
        }
        $p = (array) ($o['point'] ?? []);

        return trim((string) ($p['name'] ?? '')) !== '' ? [['id' => 'p1'] + $p + ['on' => true]] : [];
    }

    /** نقاط الاستلام الفعّالة كما يراها الزبون: الاسم والعنوان والإرشادات والساعات والصورة والموقع ورابط الاتجاهات */
    public static function points(Branch $branch): array
    {
        if (empty((($branch->menu_ordering ?? [])['point'] ?? [])['on'])) {
            return [];
        }
        $out = [];
        foreach (self::rawPoints($branch) as $p) {
            if (($p['on'] ?? true) === false || trim((string) ($p['name'] ?? '')) === '') {
                continue;
            }
            $lat = is_numeric($p['lat'] ?? null) ? (float) $p['lat'] : null;
            $lng = is_numeric($p['lng'] ?? null) ? (float) $p['lng'] : null;
            // رابط الاتجاهات: الرابط الذي لصقه التاجر، وإلا من الموقع المحدد على الخريطة (TAS-3047)
            $map = ($p['map'] ?? null) ?: ($lat !== null && $lng !== null ? 'https://www.google.com/maps/dir/?api=1&destination='.$lat.','.$lng : null);
            $out[] = ['id' => (string) ($p['id'] ?? 'p1'), 'on' => true, 'name' => trim($p['name']), 'address' => $p['address'] ?? null, 'map' => $map, 'note' => $p['note'] ?? null,
                'hours' => $p['hours'] ?? null, 'photo' => MenuDesign::mediaUrl($p['photo'] ?? null), 'logo' => MenuDesign::mediaUrl($p['logo'] ?? null), 'lat' => $lat, 'lng' => $lng];
        }

        return $out;
    }

    /** نقطة استلام بمعرّفها، وبلا معرّف الأولى. null = الاستلام من المحل (أو المعرّف غير متاح) */
    public static function point(Branch $branch, ?string $id = null): ?array
    {
        $all = self::points($branch);

        return $id === null ? ($all[0] ?? null) : (collect($all)->firstWhere('id', $id));
    }

    /** شعار نقطة الاستلام (TAS-3776): منفصل عن شعار المتجر، ويظهر في شارة الذيل وخيار الاستلام وصفحة الطلب. null = أيقونة متجر */
    public static function pointLogo(?Branch $branch, ?string $id = null): ?string
    {
        return $branch ? (self::point($branch, $id)['logo'] ?? null) : null;
    }

    /** نقطة الطلب المحفوظ: بمعرّفها، وللطلبات القديمة بلا معرّف بالاسم */
    public static function pointOf(Branch $branch, array $contact): ?array
    {
        if (empty($contact['point'])) {
            return null;
        }

        return ! empty($contact['point_id']) ? self::point($branch, $contact['point_id']) : collect(self::points($branch))->firstWhere('name', $contact['point']);
    }

    /** قواعد نقطة الاستلام بالبادئة (ordering.points.* في المنيو، وpoint في نافذة الفرع) */
    public static function pointRules(string $prefix): array
    {
        return [
            "$prefix.on" => ['nullable', 'boolean'],
            "$prefix.name" => ["required_if_accepted:$prefix.on", 'nullable', 'string', 'max:80'],
            "$prefix.address" => ['nullable', 'string', 'max:200'],
            "$prefix.map" => ['nullable', 'url', 'max:500'],
            "$prefix.note" => ['nullable', 'string', 'max:200'],
            "$prefix.lat" => ['nullable', 'numeric', 'between:-90,90', "required_with:$prefix.lng"],
            "$prefix.lng" => ['nullable', 'numeric', 'between:-180,180', "required_with:$prefix.lat"],
            "$prefix.logo" => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB],
            "$prefix.logo_remove" => ['nullable', 'boolean'],
        ];
    }

    /** قواعد كل نقطة في قائمة إعداد المنيو: الاسم إجباري، والساعات والصورة اختياريتان */
    public static function pointsRules(): array
    {
        $each = self::pointRules('ordering.points.*');
        $each['ordering.points.*.name'] = ['required', 'string', 'max:80'];

        return ['ordering.points.*.id' => ['nullable', 'string', 'regex:/^[a-z0-9]{2,12}$/'], 'ordering.points.*.hours' => ['nullable', 'string', 'max:80'],
            'ordering.points.*.photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB],
            'ordering.points.*.photo_remove' => ['nullable', 'boolean']] + $each;
    }

    /** نقطة الاستلام كما تُحفظ: الموقع من الخريطة أولًا، وإلا من الرابط الملصوق */
    public static function cleanPoint(array $p): array
    {
        $out = ['on' => (bool) ($p['on'] ?? false)] + array_map(fn ($v) => trim((string) $v) ?: null, array_intersect_key($p, array_flip(['name', 'address', 'map', 'note'])));
        if (is_numeric($p['lat'] ?? null) && is_numeric($p['lng'] ?? null)) {
            [$out['lat'], $out['lng']] = [round((float) $p['lat'], 7), round((float) $p['lng'], 7)];
        } elseif (! empty($p['map']) && ($c = MapLink::coords($p['map']))) {
            [$out['lat'], $out['lng']] = $c;
        }

        return $out;
    }

    /** قائمة النقاط كما تُحفظ: المعرّف ثابت (أو جديد)، والصورة تُرفع أو تبقى أو تُحذف، والنقطة بلا اسم تُهمل */
    public static function cleanPoints(Branch $branch, array $in): array
    {
        $old = collect(self::rawPoints($branch))->keyBy(fn ($p) => (string) ($p['id'] ?? ''));
        $out = [];
        foreach (array_slice(array_values(array_filter($in, 'is_array')), 0, self::MAX_POINTS) as $p) {
            if (trim((string) ($p['name'] ?? '')) === '') {
                continue;
            }
            $id = preg_match('/^[a-z0-9]{2,12}$/', (string) ($p['id'] ?? '')) && ! isset($out[$p['id']]) ? $p['id'] : Str::lower(Str::random(6));
            $photo = $old->get($id)['photo'] ?? null;
            if (($p['photo'] ?? null) instanceof UploadedFile || ! empty($p['photo_remove'])) {
                $photo && Storage::disk('local')->delete($photo);
                $photo = ($p['photo'] ?? null) instanceof UploadedFile ? MenuDesign::storeMedia($branch->establishment, $p['photo'], 'photo') : null;
            }
            $logo = self::keepLogo($branch, $old->get($id)['logo'] ?? null, $p);
            $out[$id] = ['id' => $id] + self::cleanPoint(['on' => $p['on'] ?? true] + $p) + ['hours' => trim((string) ($p['hours'] ?? '')) ?: null, 'photo' => $photo, 'logo' => $logo];
        }
        // صور النقاط المحذوفة وشعاراتها
        $old->each(fn ($p, $id) => ! isset($out[$id]) && array_map(fn ($f) => Storage::disk('local')->delete($f), array_filter([$p['photo'] ?? null, $p['logo'] ?? null])));

        return array_values($out);
    }

    /** يحفظ النقطة الأولى من نافذة الفرع دون المساس ببقية النقاط ولا إعدادات الطلب */
    public static function savePoint(Branch $branch, array $p): void
    {
        $point = self::cleanPoint($p);
        $points = self::rawPoints($branch);
        if ($point['name'] ?? null) {
            $points[0] = ['id' => $points[0]['id'] ?? 'p1', 'on' => $points[0]['on'] ?? true] + Arr::except($point, ['on'])
                + ['hours' => $points[0]['hours'] ?? null, 'photo' => $points[0]['photo'] ?? null, 'logo' => self::keepLogo($branch, $points[0]['logo'] ?? null, $p)];
        }
        $branch->menu_ordering = array_merge((array) ($branch->menu_ordering ?? []), ['point' => $point, 'points' => array_values($points)]);
    }

    /** شعار النقطة كما يُحفظ: يُرفع جديد (PNG شفاف يبقى شفافًا) أو يُحذف أو يبقى الحالي */
    private static function keepLogo(Branch $branch, ?string $old, array $p): ?string
    {
        $file = $p['logo'] ?? null;
        if (! $file instanceof UploadedFile && empty($p['logo_remove'])) {
            return $old;
        }
        $old && Storage::disk('local')->delete($old);

        return $file instanceof UploadedFile ? MenuDesign::storeMedia($branch->establishment ?? auth()->user()->establishment, $file, 'logo') : null; // فرع جديد لم يُربط بمنشأته بعد
    }

    /** مناطق التوصيل الصالحة فقط: دائرة بنصف قطر (كم) حول المحل، أو مضلع بثلاث نقاط على الأقل */
    public static function cleanZones(array $zones): array
    {
        $out = [];
        foreach (array_slice($zones, 0, self::MAX_ZONES) as $z) {
            $z = (array) $z;
            $shape = ($z['shape'] ?? 'circle') === 'polygon' ? 'polygon' : 'circle';
            $points = array_values(array_filter(array_map(fn ($p) => is_array($p) && count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1])
                ? [round((float) $p[0], 6), round((float) $p[1], 6)] : null, (array) ($z['points'] ?? []))));
            $radius = round((float) ($z['radius'] ?? 0), 2);
            if (($shape === 'circle' && $radius <= 0) || ($shape === 'polygon' && count($points) < 3)) {
                continue;
            }
            $out[] = ['name' => mb_substr(trim((string) ($z['name'] ?? '')), 0, 60) ?: __('منطقة :n', ['n' => count($out) + 1]), 'shape' => $shape,
                'radius' => $shape === 'circle' ? min($radius, 100) : null, 'points' => $shape === 'polygon' ? array_slice($points, 0, 60) : [],
                'fee' => round(max(0, (float) ($z['fee'] ?? 0)), 2), 'min' => round(max(0, (float) ($z['min'] ?? 0)), 2)];
        }

        return $out;
    }

    /** المنطقة التي يقع فيها الموقع (الأقل رسومًا عند التداخل)، أو null خارج النطاق */
    /**
     * مركز دوائر التوصيل: موقع الفرع، والفرع السحابي بلا موقع ظاهر (TAS-2866) فمركزه موقع المطبخ المحفوظ في إعدادات الطلب،
     * وإلا موقع نقطة الاستلام (مفعّلة أو لا). hidden = لا تظهر علامته للزبون.
     *
     * @return array{lat: float, lng: float, hidden: bool}|null
     */
    public static function origin(Branch $branch): ?array
    {
        if (! $branch->isCloud()) {
            return $branch->lat !== null && $branch->lng !== null ? ['lat' => (float) $branch->lat, 'lng' => (float) $branch->lng, 'hidden' => false] : null;
        }
        $ok = fn ($p) => is_numeric($p['lat'] ?? null) && is_numeric($p['lng'] ?? null);
        $o = (array) (($branch->menu_ordering ?? [])['origin'] ?? []);
        // موقع نقطة الاستلام يبقى موقع المطبخ حتى لو أُوقف الاستلام منها
        $o = $ok($o) ? $o : (array) (($branch->menu_ordering ?? [])['point'] ?? []);

        return $ok($o) ? ['lat' => (float) $o['lat'], 'lng' => (float) $o['lng'], 'hidden' => true] : null;
    }

    public static function zoneFor(Branch $branch, array $zones, float $lat, float $lng): ?array
    {
        $o = self::origin($branch);
        $in = array_filter($zones, fn ($z) => $z['shape'] === 'circle'
            ? $o !== null && self::distanceKm($o['lat'], $o['lng'], $lat, $lng) <= $z['radius']
            : self::inPolygon($z['points'], $lat, $lng));
        usort($in, fn ($a, $b) => $a['fee'] <=> $b['fee']);

        return $in[0] ?? null;
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = fn ($d) => deg2rad($d);
        $a = sin($r($lat2 - $lat1) / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($r($lng2 - $lng1) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** النقطة داخل المضلع (نقاطه [lat, lng]) بطريقة تقاطع الأشعة */
    public static function inPolygon(array $points, float $lat, float $lng): bool
    {
        $in = false;
        for ($i = 0, $j = count($points) - 1; $i < count($points); $j = $i++) {
            [$yi, $xi] = $points[$i];
            [$yj, $xj] = $points[$j];
            if ((($yi > $lat) !== ($yj > $lat)) && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $in = ! $in;
            }
        }

        return $in;
    }

    /** طرق منيو التجزئة */
    public const RETAIL = ['pickup', 'delivery'];

    /** متجر الفرع المفعّل: إليه تصل طلبات منيو التجزئة */
    public static function store(Branch $branch): ?OnlineStore
    {
        return OnlineStore::query()->where(['branch_id' => $branch->id, 'is_active' => true])->orderBy('id')->first();
    }

    /** @return list<string> الطرق المفعّلة (فارغة = المنيو للعرض فقط) */
    public static function enabled(Branch $branch): array
    {
        if (! RestaurantOrders::branchOn($branch)) {
            // منيو التجزئة (TAS-2970): الاستلام والتوصيل فقط، وبما يتيحه متجر الفرع؛ بلا متجر فالمنيو للعرض
            $store = BranchMenu::retail($branch) ? self::store($branch) : null;

            return $store ? array_values(array_filter(self::RETAIL, fn ($m) => self::settings($branch)[$m]['on'] && ($m === 'pickup' ? $store->offersPickup() : $store->delivery))) : [];
        }

        $on = array_keys(array_filter(self::settings($branch), fn ($m) => $m['on']));

        // الفرع السحابي بلا نقطة استلام محددة: لا يعرف الزبون أين يستلم، فلا استلام حتى يحددها التاجر (طلب حسن 06/12)
        return $branch->isCloud() && ! self::point($branch) ? array_values(array_diff($on, ['pickup', 'curbside'])) : $on;
    }

    /** قواعد التحقق لنموذج الإعدادات (الحقول بأسماء ordering[method][key]) */
    public static function rules(): array
    {
        $r = [];
        foreach (array_keys(self::METHODS) as $m) {
            $r["ordering.$m.on"] = ['nullable', 'boolean'];
            $r["ordering.$m.minutes"] = ['nullable', 'integer', 'min:0', 'max:240'];
            $r["ordering.$m.timing"] = ['nullable', 'in:'.implode(',', self::TIMING)];
            $r["ordering.$m.pay"] = ['nullable', 'array'];
            $r["ordering.$m.pay.*"] = ['in:'.implode(',', MenuPayments::KEYS)];
            $r["ordering.$m.pay_sent"] = ['nullable', 'boolean'];
            $r["ordering.$m.pay_default"] = ['nullable', 'in:'.implode(',', MenuPayments::KEYS)];
            $r["ordering.$m.limits"] = ['nullable', 'array'];
            $r["ordering.$m.limits.*.min"] = ['nullable', 'numeric', 'min:0', 'max:'.MenuPayments::MAX_LIMIT];
            $r["ordering.$m.limits.*.max"] = ['nullable', 'numeric', 'min:0', 'max:'.MenuPayments::MAX_LIMIT];
        }
        foreach (array_keys(self::CAR_FIELDS) as $f) {
            $r["ordering.curbside.fields.$f"] = ['nullable', 'in:required,optional,off'];
        }

        return $r + [
            'ordering.pickup.schedule' => ['nullable', 'boolean'],
            'ordering.customer' => ['nullable', 'in:'.implode(',', array_keys(self::CUSTOMER_MODES))],
            'ordering.accept' => ['nullable', 'in:'.implode(',', array_keys(self::ACCEPT_MODES))],
            'ordering.dine_in.seating' => ['nullable', 'array'], 'ordering.dine_in.seating.*' => ['in:'.implode(',', array_keys(self::SEATING))],
            'ordering.dine_in.sessions' => ['nullable', 'array'], 'ordering.dine_in.sessions.*' => ['in:'.implode(',', array_keys(self::SESSIONS))],
            'ordering.dine_in.guests' => ['nullable', 'boolean'], 'ordering.dine_in.max_guests' => ['nullable', 'integer', 'min:1', 'max:50'],
            'ordering.delivery.fee' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'ordering.delivery.min' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'ordering.delivery.area' => ['nullable', 'string', 'max:200'],
            'ordering.delivery.zones' => ['nullable', 'string', 'max:20000'], // JSON من محرر الخريطة
            'ordering.schedule.slot' => ['nullable', 'in:'.implode(',', self::SLOTS)],
            'ordering.schedule.days' => ['nullable', 'integer', 'min:0', 'max:14'], // الصيغة القديمة بالأيام
            'ordering.schedule.ahead' => ['nullable', 'integer', 'min:0', 'max:'.max(self::AHEAD_UNITS)],
            'ordering.schedule.unit' => ['nullable', 'in:'.implode(',', array_keys(self::AHEAD_UNITS))],
            'ordering.schedule.lead' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'ordering.schedule.capacity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'ordering.schedule.hours' => ['nullable', 'boolean'],
            // المواعيد المحددة (TAS-3639): times_sent يميّز القائمة الفارغة عن غيابها
            'ordering.schedule.mode' => ['nullable', 'in:slots,fixed'],
            'ordering.schedule.times_sent' => ['nullable', 'boolean'],
            'ordering.schedule.times' => ['nullable', 'array', 'max:'.self::MAX_TIMES],
            'ordering.schedule.times.*.time' => ['required', 'date_format:H:i'],
            'ordering.schedule.times.*.name' => ['nullable', 'string', 'max:40'],
            'ordering.schedule.times.*.name_en' => ['nullable', 'string', 'max:40'],
            'ordering.schedule.times.*.cutoff' => ['nullable', 'date_format:H:i'],
            'ordering.schedule.times.*.cutoff_day' => ['nullable', 'in:0,1'],
            'ordering.schedule.times.*.days' => ['nullable', 'array'], 'ordering.schedule.times.*.days.*' => ['integer', 'between:0,6'],
            'ordering.schedule.times.*.methods' => ['nullable', 'array'], 'ordering.schedule.times.*.methods.*' => ['in:'.implode(',', array_keys(self::METHODS))],
            'ordering.schedule.times.*.capacity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'ordering.changes' => ['nullable', 'array'], 'ordering.changes.customer' => ['nullable', 'boolean'],
            'ordering.changes.until' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'ordering.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'ordering.lng' => ['nullable', 'numeric', 'between:-180,180'],
        ] + ['ordering.points_sent' => ['nullable', 'boolean']] + self::pointsRules() + array_merge(self::pointRules('ordering.point'), [
            // القائمة الجديدة تُغني عن اسم النقطة الواحدة، وتلزم نقطة واحدة على الأقل متى فُعّل الاستلام من نقطة
            'ordering.point.name' => ['exclude_with:ordering.points_sent', 'required_if_accepted:ordering.point.on', 'nullable', 'string', 'max:80'],
            'ordering.points' => ['exclude_without:ordering.points_sent', 'required_if_accepted:ordering.point.on', 'array', 'max:'.self::MAX_POINTS],
        ]);
    }

    /** يحفظ ما أرسله النموذج (الحقول الغائبة = الافتراضي)، وموقع المحل من الخريطة في الفرع نفسه */
    public static function save(Branch $branch, array $in): void
    {
        $cur = self::settings($branch);
        $out = [];
        foreach ($cur as $m => $def) {
            $v = (array) ($in[$m] ?? []);
            $out[$m] = ['on' => (bool) ($v['on'] ?? false) && ! ($m === 'dine_in' && $branch->isCloud()), 'minutes' => (int) ($v['minutes'] ?? $def['minutes']), 'timing' => $v['timing'] ?? $def['timing'],
                // طرق الدفع (TAS-3389): النموذج يرسل pay_sent فتُقرأ القائمة ولو فارغة (فارغة = الدفع في المطعم)، وغيره يبقيها كما هي
                'pay' => $p = ! empty($v['pay_sent']) || isset($v['pay']) ? (MenuPayments::ordered((array) ($v['pay'] ?? [])) ?: ['venue']) : $def['pay'],
                // حدود المبلغ والافتراضية (TAS-3393)، والغائب يبقى كما هو
                'limits' => isset($v['limits']) || ! empty($v['pay_sent']) ? MenuPayments::cleanLimits((array) ($v['limits'] ?? [])) : $def['limits'],
                'pay_default' => in_array($d = array_key_exists('pay_default', $v) || ! empty($v['pay_sent']) ? ($v['pay_default'] ?? null) : $def['pay_default'], $p, true) ? $d : null];
        }
        $din = (array) ($in['dine_in'] ?? []);
        $out['dine_in'] += [
            'seating' => array_values(array_intersect(array_keys(self::SEATING), (array) ($din['seating'] ?? []))),
            'sessions' => array_values(array_intersect(array_keys(self::SESSIONS), (array) ($din['sessions'] ?? []))),
            'guests' => (bool) ($din['guests'] ?? $cur['dine_in']['guests']), 'max_guests' => (int) ($din['max_guests'] ?? $cur['dine_in']['max_guests']),
        ];
        $out['curbside']['fields'] = array_merge($cur['curbside']['fields'], array_intersect_key((array) ($in['curbside']['fields'] ?? []), self::CAR_FIELDS));
        $zones = $in['delivery']['zones'] ?? null;
        $out['delivery'] += [
            'fee' => round((float) ($in['delivery']['fee'] ?? 0), 2), 'min' => round((float) ($in['delivery']['min'] ?? 0), 2),
            'area' => trim((string) ($in['delivery']['area'] ?? '')) ?: null,
            'zones' => $zones === null ? $cur['delivery']['zones'] : self::cleanZones(is_string($zones) ? (array) json_decode($zones, true) : (array) $zones),
        ];
        $sch = array_merge(self::schedule($branch), array_filter((array) ($in['schedule'] ?? []), fn ($v) => $v !== null && $v !== ''));
        $sch['hours'] = (bool) ($in['schedule']['hours'] ?? false);
        // أقصى مدة (TAS-3637): ahead بوحدته، والصيغة القديمة days تُقرأ أيامًا
        if (! isset($in['schedule']['ahead']) && isset($in['schedule']['days']) && $in['schedule']['days'] !== '') {
            [$sch['ahead'], $sch['unit']] = [(int) $in['schedule']['days'], 'day'];
        }
        $unit = isset(self::AHEAD_UNITS[$sch['unit'] ?? '']) ? $sch['unit'] : 'day';
        $out['schedule'] = array_map('intval', array_intersect_key($sch, array_flip(['slot', 'lead', 'capacity'])))
            + ['ahead' => max($unit === 'day' ? 0 : 1, min(self::AHEAD_UNITS[$unit], (int) $sch['ahead'])), 'unit' => $unit, 'hours' => $sch['hours']];
        // المواعيد المحددة (TAS-3639): القائمة تُستبدل متى أُرسلت، والطريقة الثابتة بلا مواعيد تعود إلى النوافذ
        $times = ! empty($in['schedule']['times_sent']) ? self::cleanTimes((array) ($in['schedule']['times'] ?? [])) : self::schedule($branch)['times'];
        $mode = ($in['schedule']['mode'] ?? self::schedule($branch)['mode']) === 'fixed' && $times ? 'fixed' : 'slots';
        $out['schedule'] += ['mode' => $mode, 'times' => $times];
        // نقاط الاستلام (TAS-3234): القائمة من إعداد المنيو (points_sent يميّز القائمة الفارغة)، والصيغة القديمة (point) تعدّل النقطة الأولى
        $pts = ! empty($in['points_sent']) ? (array) ($in['points'] ?? []) : null;
        if ($pts === null && trim((string) ($in['point']['name'] ?? '')) !== '') {
            $pts = [['id' => self::rawPoints($branch)[0]['id'] ?? 'p1', 'on' => true] + Arr::only((array) $in['point'], ['name', 'address', 'map', 'note', 'lat', 'lng'])];
        }
        $points = $pts === null ? self::rawPoints($branch) : self::cleanPoints($branch, $pts);
        $out['points'] = $points;
        $first = collect($points)->first(fn ($p) => $p['on'] ?? true) ?? [];
        $out['point'] = ['on' => (bool) ($in['point']['on'] ?? false)] + Arr::only($first, ['name', 'address', 'map', 'note', 'lat', 'lng']);
        $out['customer'] = isset(self::CUSTOMER_MODES[$in['customer'] ?? '']) ? $in['customer'] : self::customerMode($branch, false);
        $out['accept'] = isset(self::ACCEPT_MODES[$in['accept'] ?? '']) ? $in['accept'] : self::acceptMode($branch);
        // تعديل العميل لطلبه المجدول (TAS-3403): مسموح أم لا، وحتى كم دقيقة قبل الموعد
        $chg = MenuOrderChanges::settings($branch);
        $out['changes'] = isset($in['changes']) ? ['customer' => (bool) ($in['changes']['customer'] ?? false), 'until' => max(0, min(1440, (int) ($in['changes']['until'] ?? $chg['until'])))] : $chg;
        if ($origin = (($branch->menu_ordering ?? [])['origin'] ?? null)) {
            $out['origin'] = $origin;
        }
        $branch->forceFill(['menu_ordering' => $out]);
        if (isset($in['lat'], $in['lng']) && $in['lat'] !== '' && $in['lng'] !== '') {
            $at = ['lat' => round((float) $in['lat'], 7), 'lng' => round((float) $in['lng'], 7)];
            // الفرع السحابي لا يحفظ موقعًا ظاهرًا: موقع مطبخه للتوصيل فقط
            $branch->isCloud() ? $branch->forceFill(['menu_ordering' => ['origin' => $at] + $out]) : $branch->forceFill($at);
        }
        $branch->save();
    }

    /**
     * المواعيد المتاحة للطلب المجدول: من الآن + المهلة (أو مدة التحضير إن كانت أطول) مقربة إلى بداية نافذة،
     * حتى نهاية آخر يوم مسموح، داخل ساعات عمل الفرع إن طُلب، وبلا النوافذ الممتلئة.
     *
     * @return list<array{date: string, label: string, slots: list<array{at: string, time: string}>}>
     */
    public static function slots(Branch $branch, string $method, ?Carbon $now = null, ?string $date = null): array
    {
        $sch = self::schedule($branch);
        $tz = config('app.display_timezone');
        $now = ($now ?? now())->copy()->tz($tz);
        $lead = max($sch['lead'], self::settings($branch)[$method]['minutes'] ?? 0);
        if ($sch['mode'] === 'fixed' && ($times = array_values(array_filter($sch['times'], fn ($t) => ! $t['methods'] || in_array($method, $t['methods'], true))))) {
            return self::fixedSlots($branch, $method, $sch, $times, $lead, $now, $date);
        }
        $step = $sch['slot'];
        $start = $now->copy()->addMinutes($lead)->second(0);
        $mins = $start->hour * 60 + $start->minute;
        $start->setTime(0, 0)->addMinutes((int) ceil($mins / $step) * $step);
        $last = self::lastDay($branch, $now);
        // يوم واحد يختاره العميل من التقويم (TAS-3637)، وإلا الأيام الأولى فقط وما بعدها يُطلب بيومه
        if ($date !== null) {
            $day = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $date, $tz), null, false);
            if (! $day || $day->gt($last)) {
                return [];
            }
            $start = $start->max($day);
            $end = $day->copy()->addDay();
        } else {
            $end = $now->copy()->startOfDay()->addDays(self::PRELOAD_DAYS + 1)->min($last->copy()->addDay());
        }
        if ($start >= $end) {
            return [];
        }
        $taken = $sch['capacity'] ? self::taken($branch, $start, $end) : [];
        $hoursOn = $sch['hours'] && BranchMenu::for($branch)['hours']['on'];
        $days = [];
        for ($t = $start->copy(), $n = 0; $t < $end && $n < 2000; $t->addMinutes($step), $n++) {
            if ($hoursOn && ! BranchMenu::openNow($branch, $t)) {
                continue;
            }
            $at = $t->format('Y-m-d H:i');
            if ($sch['capacity'] && ($taken[$at] ?? 0) >= $sch['capacity']) {
                continue;
            }
            $d = $t->format('Y-m-d');
            $days[$d] ??= ['date' => $d, 'label' => self::dayLabel($t, $now), 'slots' => []];
            $days[$d]['slots'][] = ['at' => $at, 'time' => $t->format('H:i')];
        }

        // لا مواعيد في الأيام الأولى (إجازة أو امتلاء): أقرب يوم بعدها خلال المدة (حتى 60 يومًا)
        for ($d = $end->copy(), $i = 0; ! $days && $date === null && $d->lte($last) && $i < 60; $d->addDay(), $i++) {
            $days = self::slots($branch, $method, $now, $d->format('Y-m-d'));
        }

        return array_values($days);
    }

    /**
     * المواعيد المحددة (TAS-3639): كل موعد في أيامه، ويُعرض ما دام وقت إقفاله لم يمض (أو المهلة إن لم يكن له إقفال)،
     * وبسعته. وإن لم يبق شيء في الأيام الأولى فأقرب يوم فيه موعد خلال المدة.
     */
    private static function fixedSlots(Branch $branch, string $method, array $sch, array $times, int $lead, Carbon $now, ?string $date): array
    {
        $tz = config('app.display_timezone');
        $last = self::lastDay($branch, $now);
        $today = $now->copy()->startOfDay();
        if ($date !== null) {
            $from = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $date, $tz), null, false);
            if (! $from || $from->gt($last) || $from->lt($today)) {
                return [];
            }
            $to = $from->copy()->addDay();
        } else {
            $from = $today->copy();
            $to = $today->copy()->addDays(self::PRELOAD_DAYS + 1)->min($last->copy()->addDay());
        }
        $taken = $sch['capacity'] || collect($times)->contains(fn ($t) => $t['capacity'] > 0) ? self::taken($branch, $from, $to) : [];
        $days = [];
        for ($d = $from->copy(); $d < $to; $d->addDay()) {
            foreach ($times as $t) {
                if ($t['days'] && ! in_array($d->dayOfWeek, $t['days'], true)) {
                    continue;
                }
                $at = $d->copy()->setTimeFromTimeString($t['time']);
                $open = $t['cutoff'] ? $now < $d->copy()->subDays($t['cutoff_day'])->setTimeFromTimeString($t['cutoff']) && $now < $at : $at >= $now->copy()->addMinutes($lead);
                $cap = $t['capacity'] ?: $sch['capacity'];
                $key = $at->format('Y-m-d H:i');
                if (! $open || ($cap && ($taken[$key] ?? 0) >= $cap)) {
                    continue;
                }
                $ds = $d->format('Y-m-d');
                $name = self::timeName($t);
                $days[$ds] ??= ['date' => $ds, 'label' => self::dayLabel($d, $now), 'slots' => []];
                $days[$ds]['slots'][] = ['at' => $key, 'time' => $t['time'], 'name' => $name, 'label' => $name ? $name.' · '.$t['time'] : $t['time']];
            }
        }
        for ($d = $to->copy(), $i = 0; ! $days && $date === null && $d->lte($last) && $i < 60; $d->addDay(), $i++) {
            $days = self::fixedSlots($branch, $method, $sch, $times, $lead, $now, $d->format('Y-m-d'));
        }

        return array_values($days);
    }

    /** وقت الموعد، ومعه اسم الموعد المحدد إن كان له اسم («المغرب · 18:00») */
    public static function slotLabel(Branch $branch, string $method, Carbon $at): string
    {
        $sch = self::schedule($branch);
        $t = $sch['mode'] === 'fixed' ? collect($sch['times'])->first(fn ($t) => $t['time'] === $at->format('H:i') && (! $t['methods'] || in_array($method, $t['methods'], true))) : null;
        $name = $t ? self::timeName($t) : null;

        return $name ? $name.' · '.$at->format('H:i') : $at->format('H:i');
    }

    /** الموعد من مواعيد يومه المتاحة (يُرفض ما بعد أقصى مدة، وما خارج الساعات، والنافذة الممتلئة) */
    public static function slotOk(Branch $branch, string $method, ?string $at): bool
    {
        if (! is_string($at) || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $at)) {
            return false;
        }

        return collect(self::slots($branch, $method, null, substr($at, 0, 10)))->pluck('slots')->flatten(1)->pluck('at')->contains($at);
    }

    /** المواعيد الأولى، ومعها يوم موعد قائم بعدها (لتعديل طلب مجدول بعيد) */
    public static function slotsWith(Branch $branch, string $method, ?string $at): array
    {
        $days = self::slots($branch, $method);
        $d = $at ? substr($at, 0, 10) : null;
        if ($d && ! collect($days)->contains('date', $d)) {
            $days = array_merge($days, self::slots($branch, $method, null, $d));
        }

        return $days;
    }

    /** حدود التقويم للعميل: أول يوم فيه موعد وآخر يوم مسموح */
    public static function range(Branch $branch, array $slots): array
    {
        $tz = config('app.display_timezone');

        return ['min' => $slots[0]['date'] ?? now()->tz($tz)->format('Y-m-d'), 'max' => self::lastDay($branch)->format('Y-m-d'), 'ahead' => self::aheadText($branch)];
    }

    /** «اليوم» أو «غدًا» أو اسم اليوم وتاريخه */
    public static function dayLabel(Carbon $t, Carbon $now): string
    {
        $diff = (int) $now->copy()->startOfDay()->diffInDays($t->copy()->startOfDay());

        return match ($diff) {
            0 => __('اليوم'), 1 => __('غدًا'), -1 => __('أمس'),
            default => __(BranchMenu::DAYS[$t->dayOfWeek]).' '.$t->format('d/m'),
        };
    }

    /** الطلبات المجدولة المعلّقة والمؤكدة في كل نافذة (للسعة) */
    private static function taken(Branch $branch, Carbon $from, Carbon $to): array
    {
        // بموعد الطلب لا بتاريخ إنشائه: الطلب المسبق قد يُحجز قبل شهور (TAS-3637)
        return TableRequest::query()->where(['branch_id' => $branch->id, 'kind' => 'order'])->whereIn('status', ['pending', 'accepted'])
            ->whereNotNull('service')->where('contact->at', '>=', $from->format('Y-m-d H:i'))->where('contact->at', '<', $to->format('Y-m-d H:i'))
            ->get(['contact'])->countBy(fn ($r) => $r->contact['at'] ?? '')->all();
    }

    /** للصفحة العامة: الطرق المفعّلة بعناوينها وشروطها ومواعيدها، وطاولات الفرع للطلب المحلي، وموقع المحل ونقطة الاستلام */
    public static function forMenu(Branch $branch): array
    {
        $s = self::settings($branch);
        $open = BranchMenu::openNow($branch);
        $methods = [];
        $store = RestaurantOrders::branchOn($branch) ? null : self::store($branch);
        $mp = app(MenuPayments::class);
        $ready = $store ? null : $mp->ready($mp->store($branch));
        foreach (self::enabled($branch) as $m) {
            $x = $s[$m];
            if ($store) {
                // التجزئة: فوري في ساعات المنيو، والتوصيل بمناطق المتجر ورسومه (يحسبها المتجر عند الطلب)
                $zones = $m === 'delivery' ? $store->activeZones()->get()->map(fn ($z) => ['id' => $z->id, 'name' => $z->name, 'fee' => (float) $z->fee, 'min' => $z->minOrder(), 'free_over' => $z->freeOver()])->all() : [];
                $methods[$m] = ['label' => self::label($branch, $m), 'minutes' => $x['minutes'], 'timing' => 'now', 'now' => $open, 'slots' => [], 'next' => null, 'pay' => $mp->retailOptions($branch, $m, $store)]
                    + ($m === 'delivery' ? ['fee' => $zones ? 0.0 : (float) ($store->delivery_fee ?? 0), 'min' => 0.0, 'area' => $x['area'], 'zones' => [], 'store_zones' => $zones,
                        'terms' => $zones ? self::deliveryTerms($zones) : self::deliveryTerms([['fee' => (float) ($store->delivery_fee ?? 0), 'min' => (float) $store->min_order,
                            'free_over' => $store->free_delivery_over !== null ? (float) $store->free_delivery_over : null]])] : []);

                continue;
            }
            $slots = $x['timing'] !== 'now' ? self::slots($branch, $m) : [];
            $methods[$m] = ['label' => self::label($branch, $m), 'minutes' => $x['minutes'], 'timing' => $x['timing'],
                // الفوري متاح في ساعات العمل فقط، والمجدول متى وُجدت مواعيد
                'now' => $x['timing'] !== 'scheduled' && $open, 'slots' => $slots, 'range' => $x['timing'] !== 'now' ? self::range($branch, $slots) : null, 'pay' => $mp->options($branch, $m, $x['pay'], $ready),
                'next' => isset($slots[0]) ? $slots[0]['label'].' '.($slots[0]['slots'][0]['label'] ?? $slots[0]['slots'][0]['time']) : null,
            ] + match ($m) {
                'dine_in' => ['seating' => array_map(fn ($k) => ['key' => $k, 'label' => __(self::SEATING[$k])], $x['seating']),
                    'sessions' => array_map(fn ($k) => ['key' => $k, 'label' => __(self::SESSIONS[$k])], $x['sessions']), 'guests' => $x['guests'], 'max_guests' => $x['max_guests']],
                'curbside' => ['fields' => array_values(array_map(fn ($f) => ['key' => $f, 'label' => __(self::CAR_LABELS[$f]), 'required' => $x['fields'][$f] === 'required'],
                    array_keys(array_filter($x['fields'], fn ($v) => $v !== 'off'))))],
                'delivery' => Arr::only($x, ['fee', 'min', 'area']) + ['zones' => array_map(fn ($z) => Arr::only($z, ['name', 'shape', 'radius', 'points', 'fee', 'min']), $x['zones']),
                    // المنطقة بلا حد أدنى تأخذ الحد العام، كما في الطلب (BUG-3296)
                    'terms' => self::deliveryTerms($x['zones'] ? array_map(fn ($z) => ['fee' => $z['fee'], 'min' => $z['min'] ?: $x['min']], $x['zones']) : [['fee' => $x['fee'], 'min' => $x['min']]])],
                default => [],
            };
        }

        return [
            'methods' => $methods,
            'customer' => self::customerMode($branch),
            'shop' => self::origin($branch),
            'point' => self::point($branch),
            // كل نقاط الاستلام الفعّالة (TAS-3234)، والأولى هي الافتراضية
            'points' => self::points($branch),
            // فرع له محل ونقطة استلام: النقطة مختارة افتراضيًا، والزبون يغيّرها إلى المحل (طلب حسن #15)
            'store_pickup' => self::point($branch) && ! $branch->isCloud() ? ['name' => $branch->name, 'map' => $branch->directionsUrl()] : null,
            // الطاولات بطابقها وقسمها وسعتها ونوعها، ليُقترح على الزبون ما يناسب عدده ونوع جلوسه (TAS-3616)
            'tables' => isset($methods['dine_in']) && DiningLayout::hasDining($branch) ? DiningLayout::tables($branch)
                ->map(fn ($t) => ['name' => TableMenuController::tableName($t)] + DiningLayout::payload($t))->values()->all() : [],
        ];
    }

    /**
     * سطر شروط التوصيل كما تُطبَّق فعلًا (BUG-3296): الرسوم والحد الأدنى من المناطق نفسها، و«مجاني» فقط حين لا رسوم،
     * و«مجاني فوق» حين يكون للمجانية حد في كل المناطق. $zones = [['fee', 'min', 'free_over'?], …].
     */
    public static function deliveryTerms(array $zones): array
    {
        $fees = array_map(fn ($z) => (float) $z['fee'], $zones);
        $mins = array_map(fn ($z) => (float) ($z['min'] ?? 0), $zones);
        $paid = array_filter($zones, fn ($z) => (float) $z['fee'] > 0);
        $out = [];
        if (! $paid) {
            $out[] = __('توصيل مجاني');
        } else {
            $low = min(array_map(fn ($z) => (float) $z['fee'], $paid));
            $out[] = count($paid) < count($zones) ? __('توصيل مجاني لبعض المناطق، ورسومه في غيرها من :f ⃁', ['f' => self::amount($low)])
                : (max($fees) > $low ? __('رسوم التوصيل من :f ⃁', ['f' => self::amount($low)]) : __('رسوم التوصيل :f ⃁', ['f' => self::amount($low)]));
            $free = array_map(fn ($z) => isset($z['free_over']) ? (float) $z['free_over'] : null, $paid);
            if (! in_array(null, $free, true)) {
                $out[] = __('مجاني للطلب فوق :f ⃁', ['f' => self::amount(max($free))]);
            }
        }
        if (max($mins) > 0) {
            $out[] = min($mins) === max($mins) ? __('الحد الأدنى للطلب :m ⃁', ['m' => self::amount(max($mins))]) : __('الحد الأدنى للطلب حسب المنطقة');
        }

        return $out;
    }

    private static function amount(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** قواعد طلب الزبون (حقول السيارة المطلوبة حسب إعداد التاجر) */
    public static function orderRules(array $methods, ?Branch $branch = null): array
    {
        $car = $branch ? self::settings($branch)['curbside']['fields'] : self::CAR_FIELDS;
        $carRule = fn (string $f, int $max) => array_merge($car[$f] === 'required' ? ['required_if:method,curbside'] : [], ['nullable', 'string', 'max:'.$max]);

        return [
            'method' => ['required', 'in:'.implode(',', $methods)],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:500'], // الموزون بالكيلو بكسوره، والحدود لكل صنف في lines (TAS-2970)
            'items.*.modifiers' => ['nullable', 'array', 'max:100'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required_unless:method,dine_in', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
            'table_id' => ['nullable', 'integer'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:50'],
            'seating' => ['nullable', 'in:'.implode(',', array_keys(self::SEATING))],
            'session' => ['nullable', 'in:'.implode(',', array_keys(self::SESSIONS))],
            'when' => ['nullable', 'in:now,scheduled'],
            'place' => ['nullable', 'in:point,shop'], // الاستلام من نقطة الاستلام (الافتراضي) أو من المحل
            'point_id' => ['nullable', 'string', 'max:12'], // نقطة الاستلام المختارة (TAS-3234)، والافتراضي الأولى
            'at' => ['required_if:when,scheduled', 'nullable', 'date_format:Y-m-d H:i'],
            'time' => ['nullable', 'string', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'car' => ['nullable', 'array'],
            'car.model' => $carRule('model', 40),
            'car.color' => $carRule('color', 20),
            'car.plate' => $carRule('plate', 20),
            'spot' => $carRule('spot', 40),
            'address' => ['required_if:method,delivery', 'nullable', 'string', 'max:300'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'zone_id' => ['nullable', 'integer'],
            'landmark' => ['nullable', 'string', 'max:150'],
            // الطلب هدية (TAS-3122): للتوصيل فقط، والمستلم غير صاحب الطلب
            'gift' => ['nullable', 'array'],
            'gift.name' => ['required_with:gift', 'nullable', 'string', 'max:60'],
            'gift.phone' => ['required_with:gift', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
            'gift.card' => ['nullable', 'string', 'max:200'],
            'gift.hide_price' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:300'],
            'pay' => ['nullable', 'in:'.implode(',', MenuPayments::KEYS)], // طريقة الدفع (TAS-3389)، والغائب = في المطعم
        ];
    }

    public static function orderAttributes(): array
    {
        return [
            'method' => __('طريقة الطلب'), 'items' => __('الأصناف'), 'name' => __('الاسم'), 'phone' => __('الجوال'), 'table_id' => __('الطاولة'),
            'guests' => __('عدد الأشخاص'), 'time' => __('وقت الاستلام'), 'at' => __('الموعد'), 'seating' => __('نوع الجلوس'), 'session' => __('الجلسة'),
            'car.model' => __('نوع السيارة'), 'car.color' => __('اللون'), 'car.plate' => __('رقم اللوحة'), 'spot' => __('موقع الوقوف'),
            'address' => __('العنوان'), 'lat' => __('الموقع على الخريطة'), 'notes' => __('الملاحظة'), 'landmark' => __('علامة مميزة'),
            'gift.name' => __('اسم المستلم'), 'gift.phone' => __('جوال المستلم'), 'gift.card' => __('رسالة البطاقة'),
        ];
    }

    /** طلب الزبون من المنيو: يُتحقق من الأصناف والنفاد والموعد والمنطقة والحد الأدنى، ويُحفظ معلّقًا ويُبلَّغ الكاشير */
    /**
     * طلب منيو التجزئة (TAS-2970): يصير طلبًا إلكترونيًا على متجر الفرع بأسعاره ومخزونه ومناطقه،
     * فيصل صفحة الطلبات الإلكترونية ونقطة البيع، ويتابعه العميل من رابط الطلب.
     */
    public function retailOrder(Branch $branch, array $data, ?Party $customer = null): OnlineOrder
    {
        $data = self::withCustomer($branch, $data, $customer);
        if (! BranchMenu::openNow($branch)) {
            throw ValidationException::withMessages(['items' => __('الطلب من المنيو متاح :hours. يمكنك تصفح القائمة الآن.', ['hours' => BranchMenu::hoursText($branch)])]);
        }
        // الأصناف الظاهرة في المنيو فقط، بخطوة كل صنف وحدّيه
        [, $sub] = $this->requests->lines($branch, $data['items']);
        $store = self::store($branch);
        // حدود الوسائل بمبلغ الأصناف ورسوم التوصيل المعروفة (TAS-3393)، والمتجر يتحقق بالإجمالي الدقيق عند الطلب
        $fee = $data['method'] === 'delivery' ? (float) (! empty($data['zone_id']) ? $store->activeZones()->whereKey($data['zone_id'])->value('fee') : $store->delivery_fee) : 0.0;
        $mp = app(MenuPayments::class);
        $pay = $mp->choose($branch, $data['method'], $data['pay'] ?? null, round($sub + $fee, 2), $mp->retailOptions($branch, $data['method'], $store));

        return app(OnlineOrderService::class)->place($store, [
            'payment' => match ($pay) {
                'cards' => 'card', 'venue' => null, default => $pay
            },
            'fulfilment' => $data['method'], 'name' => $data['name'], 'phone' => $data['phone'],
            'address' => $data['address'] ?? null, 'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null, 'zone_id' => $data['zone_id'] ?? null,
            'notes' => mb_substr(collect(['من المنيو الإلكتروني', filled($data['landmark'] ?? null) ? __('علامة مميزة: :m', ['m' => trim($data['landmark'])]) : null,
                ($g = self::gift($data)) ? self::giftText($g) : null, filled($data['notes'] ?? null) ? trim($data['notes']) : null])->filter()->implode(' — '), 0, 500),
            'items' => array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'quantity' => (float) $i['quantity'], 'modifiers' => $i['modifiers'] ?? [], 'note' => $i['note'] ?? null], $data['items']),
        ], $customer);
    }

    public function order(Branch $branch, array $data, ?Party $customer = null): TableRequest
    {
        $data = self::withCustomer($branch, $data, $customer);
        $method = $data['method'];
        $s = self::settings($branch)[$method];
        $at = $this->when($branch, $method, $s, $data);
        $phone = isset($data['phone']) ? preg_replace('/\s+/', '', $data['phone']) : null;
        if ($phone && TableRequest::query()->where(['branch_id' => $branch->id, 'kind' => 'order', 'status' => 'pending'])->whereNotNull('service')
            ->where('contact->phone', $phone)->count() >= self::MAX_PENDING) {
            throw ValidationException::withMessages(['phone' => __('لديك طلبات بانتظار التأكيد. انتظر قليلًا أو اتصل بالمطعم.')]);
        }
        $table = null;
        $seat = [];
        if ($method === 'dine_in') {
            if (! empty($data['table_id'])) {
                $table = DiningTable::query()->where(['branch_id' => $branch->id, 'is_active' => true])->find((int) $data['table_id'])
                    ?? throw ValidationException::withMessages(['table_id' => __('الطاولة غير موجودة. اخترها من القائمة.')]);
            }
            // الخيارات التي أتاحها التاجر فقط: خيار واحد يُختار تلقائيًا، وأكثر من خيار يُطلب من الزبون
            foreach (['seating' => self::SEATING, 'sessions' => self::SESSIONS] as $k => $all) {
                $field = $k === 'seating' ? 'seating' : 'session';
                $v = $data[$field] ?? null;
                if (! $s[$k]) {
                    continue;
                }
                if (! in_array($v, $s[$k], true)) {
                    if (count($s[$k]) > 1 || $v !== null) {
                        throw ValidationException::withMessages([$field => $k === 'seating' ? __('اختر نوع الجلوس.') : __('اختر الجلسة.')]);
                    }
                    $v = $s[$k][0];
                }
                $seat[$field] = __($all[$v]);
            }
            if (! $s['guests']) {
                $data['guests'] = null;
            } elseif (($data['guests'] ?? 0) > $s['max_guests']) {
                throw ValidationException::withMessages(['guests' => __('أقصى عدد للأشخاص :n.', ['n' => $s['max_guests']])]);
            }
        }
        [$items, $total] = $this->requests->lines($branch, $data['items']);
        $fee = 0.0;
        $zone = null;
        if ($method === 'delivery') {
            [$fee, $min] = [$s['fee'], $s['min']];
            if ($s['zones']) {
                if (! isset($data['lat'], $data['lng'])) {
                    throw ValidationException::withMessages(['lat' => __('حدد موقعك على الخريطة لنتحقق من نطاق التوصيل.')]);
                }
                $zone = self::zoneFor($branch, $s['zones'], (float) $data['lat'], (float) $data['lng'])
                    ?? throw ValidationException::withMessages(['lat' => __('موقعك خارج نطاق التوصيل. اختر الاستلام أو موقعًا آخر.')]);
                [$fee, $min] = [$zone['fee'], $zone['min'] ?: $s['min']];
            }
            if ($min > 0 && $total < $min) {
                throw ValidationException::withMessages(['items' => __('الحد الأدنى لطلب التوصيل :min ⃁.', ['min' => number_format($min, 2)])]);
            }
        }
        // طريقة الدفع بمبلغ الطلب كاملًا (TAS-3393): حدود كل وسيلة تُفرض بعد حساب الأصناف والتوصيل
        $pay = app(MenuPayments::class)->choose($branch, $method, $data['pay'] ?? null, round($total + $fee, 2));
        $c = (array) ($data['car'] ?? []);
        $car = $method === 'curbside' ? implode(' — ', array_filter([trim((string) ($c['model'] ?? '')), trim((string) ($c['color'] ?? '')),
            trim((string) ($c['plate'] ?? '')) !== '' ? __('لوحة :p', ['p' => trim($c['plate'])]) : null])) : null;
        $map = $method === 'delivery' && isset($data['lat'], $data['lng']) ? 'https://maps.google.com/?q='.round((float) $data['lat'], 6).','.round((float) $data['lng'], 6) : null;
        $point = in_array($method, ['pickup', 'curbside'], true) && ! (($data['place'] ?? null) === 'shop' && ! $branch->isCloud()) ? self::point($branch, $data['point_id'] ?? null) : null;
        if (! $point && ! empty($data['point_id']) && ($data['place'] ?? null) !== 'shop' && in_array($method, ['pickup', 'curbside'], true)) {
            throw ValidationException::withMessages(['point_id' => __('نقطة الاستلام المختارة لم تعد متاحة. اختر نقطة أخرى.')]);
        }
        $contact = array_filter([
            'name' => trim($data['name']), 'phone' => $phone, 'at' => $at?->format('Y-m-d H:i'),
            'time' => $at ? self::dayLabel($at, now()->tz(config('app.display_timezone'))).' '.self::slotLabel($branch, $method, $at) : null, 'car' => $car ?: null,
            'spot' => $method === 'curbside' ? (trim((string) ($data['spot'] ?? '')) ?: null) : null, 'seating' => $seat['seating'] ?? null, 'session' => $seat['session'] ?? null,
            'address' => $method === 'delivery' ? trim($data['address']) : null, 'map' => $map, 'zone' => $zone['name'] ?? null, 'fee' => $fee ?: null,
            'point' => $point['name'] ?? null,
            'point_id' => $point['id'] ?? null,
            'landmark' => $method === 'delivery' ? (trim((string) ($data['landmark'] ?? '')) ?: null) : null,
            'gift' => $method === 'delivery' ? self::gift($data) : null,
            'pay' => $pay === 'venue' ? null : $pay,
        ], fn ($v) => $v !== null && $v !== '');

        $req = TableRequest::create([
            'establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'dining_table_id' => $table?->id, 'kind' => 'order', 'service' => $method,
            'items' => $items, 'total' => round($total + $fee, 2), 'guests' => $method === 'dine_in' ? ($data['guests'] ?? null) : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null, 'contact' => $contact, 'party_id' => $customer?->id,
            // الدفع الإلكتروني: لا يصل الكاشير حتى يتأكد الدفع (MenuPayments::paid يبلّغه)
            'status' => $pay === 'venue' ? 'pending' : MenuPayments::UNPAID,
        ]);
        if ($pay !== 'venue') {
            return $req;
        }
        $what = implode(__('، '), array_map(fn ($i) => $i['quantity'].' × '.$i['name'], array_slice($items, 0, 4))).(count($items) > 4 ? '…' : '');
        $title = $at ? __('طلب :m مجدول :t من المنيو: :name', ['m' => self::label($branch, $method), 't' => $contact['time'], 'name' => $contact['name']])
            : __('طلب :m من المنيو: :name', ['m' => self::label($branch, $method), 'name' => $contact['name']]);
        $this->requests->arrive($req, $title, $what);

        return $req;
    }

    /**
     * العميل الداخل بحسابه (TAS-3157): الطلب باسمه وجواله من حسابه، والمنيو الذي يشترط الدخول يرفض الطلب بلا حساب.
     */
    private static function withCustomer(Branch $branch, array $data, ?Party $customer): array
    {
        if (! $customer) {
            if (self::customerMode($branch) === 'login') {
                throw ValidationException::withMessages(['login' => __('سجّل دخولك برقم جوالك لإرسال الطلب.')]);
            }

            return $data;
        }

        return ['name' => mb_substr($customer->name ?: ($data['name'] ?? ''), 0, 60), 'phone' => $customer->phone ?: ($data['phone'] ?? null)] + $data;
    }

    /**
     * موعد الطلب: null = فوري (متاح في ساعات العمل فقط، ويُقترح أقرب موعد خارجها)، أو موعد من المواعيد المتاحة.
     * «time» القديم (ساعة اليوم للاستلام) يُقرأ موعدًا اليوم.
     */
    private function when(Branch $branch, string $method, array $s, array $data): ?Carbon
    {
        $tz = config('app.display_timezone');
        $at = $data['at'] ?? (! empty($data['time']) ? now()->tz($tz)->format('Y-m-d').' '.$data['time'] : null);
        $scheduled = ($data['when'] ?? null) === 'scheduled' || (($data['when'] ?? null) === null && $at !== null);
        if (! $scheduled) {
            if ($s['timing'] === 'scheduled') {
                throw ValidationException::withMessages(['at' => __('هذه الطريقة بموعد فقط. اختر الموعد.')]);
            }
            if (! BranchMenu::openNow($branch)) {
                $next = $s['timing'] !== 'now' ? (self::slots($branch, $method)[0] ?? null) : null;
                throw ValidationException::withMessages(['items' => $next
                    ? __('المطعم مغلق الآن (:hours). أقرب موعد متاح :t، اختر «مجدول».', ['hours' => BranchMenu::hoursText($branch), 't' => $next['label'].' '.$next['slots'][0]['time']])
                    : __('الطلب من المنيو متاح :hours. يمكنك تصفح القائمة الآن.', ['hours' => BranchMenu::hoursText($branch)])]);
            }

            return null;
        }
        if ($s['timing'] === 'now') {
            throw ValidationException::withMessages(['at' => __('هذه الطريقة للطلب الفوري فقط.')]);
        }
        if (! self::slotOk($branch, $method, $at)) {
            throw ValidationException::withMessages(['at' => $at && substr($at, 0, 10) > self::lastDay($branch)->format('Y-m-d')
                ? __('الطلب المسبق متاح حتى :d (:n). اختر تاريخًا أقرب.', ['d' => self::lastDay($branch)->format('d/m/Y'), 'n' => self::aheadText($branch)])
                : __('الموعد غير متاح. اختر موعدًا آخر من القائمة.')]);
        }

        return Carbon::createFromFormat('Y-m-d H:i', $at, $tz);
    }

    /** نص الطريقة والزبون للكاشير والمطبخ: «مجدول: غدًا 13:30 — أحمد — 05… — تويوتا — أبيض — لوحة …» */
    /**
     * موعد الطلب المجدول محسوبًا وقت العرض (BUG-3557): «اليوم/غدًا/أمس/اليوم والتاريخ» والساعة، وهل فات،
     * فلا يبقى «اليوم» المحفوظ وقت الطلب بعد أيام. @return array{label: string, late: bool}|null
     */
    public static function dueAt(TableRequest $r): ?array
    {
        $at = ((array) $r->contact)['at'] ?? null;
        if (! $at) {
            return null;
        }
        $tz = config('app.display_timezone');
        $t = rescue(fn () => Carbon::createFromFormat('Y-m-d H:i', $at, $tz), null, false);

        return $t ? ['label' => self::dayLabel($t, now()->tz($tz)).' '.$t->format('H:i'), 'late' => $t->lt(now()->tz($tz))] : null;
    }

    /** تفاصيل الاستلام أو التوصيل بلا الموعد والاسم والجوال (تُعرض في أسطرها في بطاقة الطلب) */
    public static function details(TableRequest $r): string
    {
        $c = (array) $r->contact;
        unset($c['time'], $c['name'], $c['phone']);
        $copy = $r->replicate();
        $copy->contact = $c;

        return self::line($copy);
    }

    public static function line(TableRequest $r): string
    {
        $c = (array) $r->contact;
        $time = ($c['time'] ?? null) ? (($c['at'] ?? null) ? __('مجدول: :time', ['time' => $c['time']]) : __('الاستلام :time', ['time' => $c['time']])) : null;
        $spot = ($c['spot'] ?? null) ? __('الموقف: :s', ['s' => $c['spot']]) : null;
        $point = ($c['point'] ?? null) ? __('نقطة الاستلام: :p', ['p' => $c['point']]) : null;
        $zone = ($c['zone'] ?? null) ? __('المنطقة: :z', ['z' => $c['zone']]) : null;
        $mark = ($c['landmark'] ?? null) ? __('علامة مميزة: :m', ['m' => $c['landmark']]) : null;
        $gift = ($c['gift'] ?? null) ? self::giftText($c['gift']) : null;

        return collect([$time, $c['name'] ?? null, $c['phone'] ?? null, $c['seating'] ?? null, $c['session'] ?? null, $c['car'] ?? null, $spot, $point, $gift, $c['address'] ?? null, $mark, $zone])->filter()->implode(' — ');
    }

    /**
     * الهدية من الطلب (TAS-3122): المستلم وجواله، ورسالة البطاقة، وإخفاء السعر (الافتراضي نعم) — null إن لم تُطلب.
     *
     * @return array{name: string, phone: string, card?: string, hide_price: bool}|null
     */
    public static function gift(array $data): ?array
    {
        $g = $data['gift'] ?? null;
        if (! is_array($g) || trim((string) ($g['name'] ?? '')) === '') {
            return null;
        }

        return array_filter(['name' => mb_substr(trim($g['name']), 0, 60), 'phone' => preg_replace('/\s+/', '', (string) ($g['phone'] ?? '')) ?: null,
            'card' => mb_substr(trim((string) ($g['card'] ?? '')), 0, 200) ?: null], fn ($v) => $v !== null)
            + ['hide_price' => filter_var($g['hide_price'] ?? true, FILTER_VALIDATE_BOOL)];
    }

    /** «هدية إلى سارة (05…) — بلا سعر — البطاقة: كل عام وأنتِ بخير» */
    public static function giftText(array $g): string
    {
        return collect([__('هدية إلى :n', ['n' => $g['name']]).(($g['phone'] ?? null) ? ' ('.$g['phone'].')' : ''),
            ($g['hide_price'] ?? false) ? __('لا يُرفق السعر') : null, ($g['card'] ?? null) ? __('البطاقة: :c', ['c' => $g['card']]) : null])->filter()->implode(' — ');
    }
}
