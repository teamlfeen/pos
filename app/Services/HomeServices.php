<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\ServiceAppointment;
use App\Models\WorkOrder;
use App\Support\Addons;
use App\Support\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الصيانة المنزلية (TAS-3953): مركز صيانة بنوع «صيانة منزلية» (Location service_kind=home)، وإعداده في settings.home:
 * الأجهزة (تصنيفات خدماتها) وأقل خدمة لكل جهاز، وأقل مبلغ للزيارة، ومناطق الخدمة على الخريطة برسوم زيارة لكل منطقة
 * (MenuOrdering::cleanZones: دائرة حول موقع المركز أو مضلع)، وأوقات الزيارة من إعداد الحجز في المركز نفسه.
 * العميل يطلب من المتجر فيُفتح أمر شغل kind=home بالخدمات وعروض الكمية ورسوم الزيارة، ويُحجز وقته في مواعيد المركز.
 */
final class HomeServices
{
    public const DEFAULTS = ['devices' => [], 'min_visit' => 0.0, 'zones' => [], 'origin' => null];

    public const MAX_UNITS = 20;

    public const MAX_DEVICES = 12;

    /** مركز الصيانة المنزلية للمنشأة (أول مركز فعّال بهذا النوع) */
    public static function center(int $establishmentId): ?Location
    {
        return Location::with('branch')->whereHas('branch', fn ($b) => $b->where('establishment_id', $establishmentId))
            ->where('type', 'service_center')->where('service_kind', 'home')->where('is_active', true)->orderBy('id')->first();
    }

    /** المركز إن كان مفتوحًا لطلبات المتجر: إضافة الورشة مفعّلة، وفيه جهاز واحد على الأقل، والحجز مفعّل */
    public static function open(Establishment $est): ?Location
    {
        if (! Addons::on($est, 'workshop')) {
            return null;
        }
        $c = self::center($est->id);

        return $c && self::settings($c)['devices'] && $c->booking()['on'] ? $c : null;
    }

    public static function settings(Location $center): array
    {
        $s = (array) ($center->settings['home'] ?? []) + self::DEFAULTS;
        $s['min_visit'] = (float) $s['min_visit'];

        return $s;
    }

    /** مركز المناطق: الموقع المحفوظ في الإعداد، وإلا موقع الفرع */
    public static function origin(Location $center): ?array
    {
        $o = (array) (self::settings($center)['origin'] ?? []);
        if (is_numeric($o['lat'] ?? null) && is_numeric($o['lng'] ?? null)) {
            return ['lat' => (float) $o['lat'], 'lng' => (float) $o['lng']];
        }
        $b = $center->branch;

        return $b && $b->lat !== null && $b->lng !== null ? ['lat' => (float) $b->lat, 'lng' => (float) $b->lng] : null;
    }

    /** حفظ الإعداد من صفحة الصيانة المنزلية (الأجهزة والخدمة الأساسية تُفحص على أصناف المنشأة) */
    public static function save(Location $center, array $in): void
    {
        $estId = $center->branch->establishment_id;
        $cats = Category::where('establishment_id', $estId)->pluck('id')->all();
        $devices = [];
        foreach (array_slice((array) ($in['devices'] ?? []), 0, self::MAX_DEVICES) as $d) {
            $cat = (int) ($d['category_id'] ?? 0);
            if (! in_array($cat, $cats, true) || isset($devices[$cat])) {
                continue;
            }
            $base = (int) ($d['base_product_id'] ?? 0);
            $base = $base && Product::where('establishment_id', $estId)->where('category_id', $cat)->where('type', 'service')->whereKey($base)->exists() ? $base : null;
            $devices[$cat] = ['category_id' => $cat, 'base_product_id' => $base];
        }
        $o = (array) ($in['origin'] ?? []);
        $center->update(['settings' => array_merge($center->settings ?? [], ['home' => [
            'devices' => array_values($devices),
            'min_visit' => round(max(0, (float) ($in['min_visit'] ?? 0)), 2),
            'zones' => MenuOrdering::cleanZones((array) ($in['zones'] ?? [])),
            'origin' => is_numeric($o['lat'] ?? null) && is_numeric($o['lng'] ?? null) ? ['lat' => round((float) $o['lat'], 6), 'lng' => round((float) $o['lng'], 6)] : null,
        ]])]);
    }

    /**
     * الأجهزة وخدماتها بأسعار فرع المركز: [{id, name, image, base, services: [{id, name, desc, price, warranty_months}]}].
     * الخدمة صنف من نوع «خدمة» في تصنيف الجهاز، والأساسية أولًا ثم الأرخص.
     */
    public static function catalog(Location $center): array
    {
        $s = self::settings($center);
        $estId = $center->branch->establishment_id;
        $ids = array_column($s['devices'], 'category_id');
        $cats = Category::where('establishment_id', $estId)->whereIn('id', $ids)->get()->keyBy('id');
        $services = Product::where('establishment_id', $estId)->where('type', 'service')->where('is_active', true)->where('is_sellable', true)
            ->whereIn('category_id', $ids)->orderBy('price')->orderBy('id')->get()->groupBy('category_id');
        $out = [];
        foreach ($s['devices'] as $d) {
            $cat = $cats[$d['category_id']] ?? null;
            $list = $services[$d['category_id']] ?? collect();
            if (! $cat || $list->isEmpty()) {
                continue;
            }
            $base = $list->firstWhere('id', $d['base_product_id']) ? $d['base_product_id'] : $list->first()->id;
            $out[] = [
                'id' => $cat->id, 'key' => $cat->public_id, 'name' => $cat->label(), 'image' => $cat->imageUrl(), 'base' => $base,
                'services' => $list->sortBy(fn ($p) => $p->id === $base ? 0 : 1)->values()->map(fn (Product $p) => [
                    'id' => $p->id, 'key' => $p->public_id, 'name' => $p->label(), 'desc' => $p->descriptionLabel(),
                    'price' => round($p->salePrice(null, $center->branch_id), 2), 'warranty_months' => (int) $p->warranty_months,
                ])->all(),
            ];
        }

        return $out;
    }

    /** المنطقة التي يقع فيها الموقع (الأقل رسومًا عند التداخل)، وبلا مناطق تقبل أي موقع برسوم صفر؛ null = خارج النطاق */
    public static function zoneFor(Location $center, ?float $lat, ?float $lng): ?array
    {
        $zones = self::settings($center)['zones'];
        if (! $zones) {
            return ['name' => null, 'fee' => 0.0];
        }
        if ($lat === null || $lng === null) {
            return null;
        }
        $o = self::origin($center);
        $in = array_filter($zones, fn ($z) => $z['shape'] === 'circle'
            ? $o !== null && MenuOrdering::distanceKm($o['lat'], $o['lng'], $lat, $lng) <= $z['radius']
            : MenuOrdering::inPolygon($z['points'], $lat, $lng));
        usort($in, fn ($a, $b) => $a['fee'] <=> $b['fee']);

        return $in[0] ?? null;
    }

    /**
     * تسعير الطلب كما سيُفتح أمر الشغل: لكل جهاز عدد وحداته وخدماته (بلا خدمة = الخدمة الأساسية)، وكل خدمة سطر بكمية الوحدات
     * عليه أفضل عرض ساري (مثل خصم الكمية بالشرائح)، ثم رسوم الزيارة من المنطقة، وتكملة أقل مبلغ للزيارة.
     *
     * @param  list<array{id: int|string, units?: int, services?: list<int|string>}>  $devices
     * @return array{items: list<array>, promotions: list<int>, lines: list<array>, devices: list<array>, zone: ?array, subtotal: float, discount: float, visit: float, topup: float, total: float, vat: float, min_visit: float}
     */
    public static function quote(Location $center, array $devices, ?float $lat, ?float $lng, bool $strict = true): array
    {
        $catalog = collect(self::catalog($center))->keyBy('id');
        $est = $center->branch->establishment;
        $running = Promotions::running($est->id, $center->branch_id);
        $items = [];
        $chosen = [];
        foreach (array_slice($devices, 0, self::MAX_DEVICES) as $d) {
            $dev = $catalog[(int) ($d['id'] ?? 0)] ?? null;
            $units = (int) ($d['units'] ?? 1);
            if (! $dev || $units < 1) {
                continue;
            }
            $units = min($units, self::MAX_UNITS);
            $ids = array_values(array_intersect(array_column($dev['services'], 'id'), array_map('intval', (array) ($d['services'] ?? []))));
            $ids = $ids ?: [$dev['base']]; // أقل خدمة للزيارة: الجهاز بلا خدمة مختارة يأخذ خدمته الأساسية (الفحص أو الغسيل)
            $chosen[] = ['id' => $dev['id'], 'name' => $dev['name'], 'units' => $units, 'services' => $ids];
            foreach ($ids as $pid) {
                $key = array_search($pid, array_column($items, 'product_id'), true);
                if ($key !== false) { // الخدمة نفسها على جهازين بالتصنيف نفسه لا تحدث، لكن نجمعها احتياطًا
                    $items[$key]['quantity'] += $units;

                    continue;
                }
                $items[] = ['product_id' => $pid, 'unit_id' => null, 'quantity' => $units];
            }
        }
        if (! $items) {
            throw ValidationException::withMessages(['devices' => __('اختر جهازًا واحدًا على الأقل وعدد وحداته.')]);
        }
        $products = Product::with('units', 'branchPrices', 'taxRate')->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        foreach ($items as &$i) {
            $p = $products[$i['product_id']];
            $price = round($p->salePrice(null, $center->branch_id), 2);
            $best = $p->no_discount ? ['promotion' => null, 'discount' => 0.0] : Promotions::best($running, $p, (float) $i['quantity'], $price, 1.0);
            $i += ['price' => $price, 'discount' => $best['discount']];
            if ($best['promotion']) {
                $i['promotion'] = $best['promotion']->name;
                $i['promotion_id'] = $best['promotion']->id;
            }
        }
        unset($i);
        $zone = self::zoneFor($center, $lat, $lng);
        if (! $zone && $strict) {
            throw ValidationException::withMessages(['location' => $lat === null ? __('حدد موقعك على الخريطة لنعرف هل نصل إليك.') : __('موقعك خارج منطقة الخدمة.')]);
        }
        $subtotal = round(array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)), 2);
        $discount = round(array_sum(array_column($items, 'discount')), 2);
        $visit = round((float) ($zone['fee'] ?? 0), 2);
        if ($visit > 0) {
            $items[] = ['product_id' => self::feeProduct($est->id, 'HS-VISIT')->id, 'unit_id' => null, 'quantity' => 1, 'price' => $visit, 'discount' => 0];
        }
        $min = self::settings($center)['min_visit'];
        $topup = $min > 0 ? round(max(0, $min - ($subtotal - $discount + $visit)), 2) : 0.0;
        if ($topup > 0) {
            $items[] = ['product_id' => self::feeProduct($est->id, 'HS-MIN')->id, 'unit_id' => null, 'quantity' => 1, 'price' => $topup, 'discount' => 0];
        }
        // الحساب النهائي بأسطر الفاتورة نفسها (الضريبة حسب الصنف والمنشأة)
        $cost = (new WorkOrder(['items' => $items, 'branch_id' => $center->branch_id]))->setRelation('establishment', $est)->costing();
        $lines = array_map(fn ($l, $i) => $l + ['promotion' => $i['promotion'] ?? null], $cost['lines'], $items);

        return ['items' => array_map(fn ($i) => array_diff_key($i, ['promotion' => 1, 'promotion_id' => 1]), $items), 'promotions' => array_values(array_unique(array_filter(array_column($items, 'promotion_id')))), 'lines' => $lines, 'devices' => $chosen, 'zone' => $zone,
            'subtotal' => $subtotal, 'discount' => $discount, 'visit' => $visit, 'topup' => $topup, 'total' => $cost['total'], 'vat' => $cost['vat'], 'min_visit' => $min];
    }

    /** صنف خدمة لرسوم الزيارة وتكملة أقل مبلغ (مستبعد من الكتالوج والبحث كرسوم التوصيل) */
    public static function feeProduct(int $establishmentId, string $sku): Product
    {
        [$name, $en] = $sku === 'HS-VISIT' ? ['رسوم الزيارة', 'Visit fee'] : ['تكملة أقل مبلغ للزيارة', 'Minimum visit charge'];

        return Product::withTemplates()->where('establishment_id', $establishmentId)->where('sku', $sku)->first()
            ?? Product::create(['establishment_id' => $establishmentId, 'sku' => $sku, 'name' => $name, 'name_en' => $en, 'type' => 'service', 'unit' => 'pcs',
                'price' => 0, 'cost' => 0, 'is_active' => true, 'is_purchasable' => false]);
    }

    /**
     * طلب العميل من المتجر: يُحجز وقت الزيارة في مواعيد المركز، ويُفتح أمر شغل منزلي بالخدمات والعنوان، والعميل من جواله.
     *
     * @param  array{name: string, phone: string, devices: array, lat: ?float, lng: ?float, address: array, date: string, time: string, problem: ?string}  $data
     */
    public function request(Location $center, array $data, ?Party $customer = null): WorkOrder
    {
        $quote = self::quote($center, $data['devices'], $data['lat'], $data['lng']);
        $est = $center->branch->establishment;
        $digits = preg_replace('/\D/', '', $data['phone']);
        $phone = '0'.substr($digits, -9);
        $item = implode('، ', array_map(fn ($d) => $d['units'] > 1 ? $d['name'].' ×'.$d['units'] : $d['name'], $quote['devices']));
        $address = array_filter(array_map(fn ($v) => is_string($v) ? mb_substr(trim($v), 0, 150) : null, array_intersect_key($data['address'], array_flip(['city', 'district', 'street', 'building', 'notes']))));

        return DB::transaction(function () use ($center, $data, $customer, $quote, $est, $phone, $item, $address) {
            $appt = app(AppointmentService::class)->book($center, [
                'date' => $data['date'], 'time' => $data['time'], 'customer_name' => $data['name'], 'customer_phone' => $phone,
                'party_id' => $customer?->id, 'item' => mb_substr($item, 0, 150), 'note' => mb_substr((string) ($data['problem'] ?? ''), 0, 500) ?: null,
            ], null);
            $party = $customer ?? Party::where('establishment_id', $est->id)->where('phone', $phone)->first()
                ?? Party::create(['establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true, 'name' => trim($data['name']), 'phone' => $phone, 'notes' => 'من طلب الصيانة المنزلية']);
            $order = WorkOrder::create([
                'establishment_id' => $est->id, 'branch_id' => $center->branch_id, 'location_id' => $center->id, 'kind' => 'home', 'source' => 'store',
                'number' => DocumentNumber::next($est->id, $center->branch_id, 'work_order', $center->branch->code),
                'party_id' => $party->id, 'item' => mb_substr($item, 0, 190), 'problem' => trim((string) ($data['problem'] ?? '')) ?: __('طلب صيانة منزلية'),
                'items' => $quote['items'], 'scheduled_at' => $appt->starts_at, 'status' => 'new',
                'intake' => ['home' => ['address' => $address ?: null, 'lat' => $data['lat'], 'lng' => $data['lng'], 'zone' => $quote['zone']['name'] ?? null, 'devices' => $quote['devices']]],
            ]);
            $appt->update(['status' => 'arrived', 'work_order_id' => $order->id, 'party_id' => $party->id]);
            Promotions::consume($quote['promotions']);

            return $order;
        });
    }

    /**
     * طلب ضمان على أمر منجز (TAS-3953): أمر منزلي جديد مرتبط بالأصلي بلا أسعار (الإصلاح على الضمان)، بالعنوان نفسه،
     * ما دام في فاتورة الأصلي سطر ضمانه سارٍ. وعند إنجازه تُسجَّل مطالبة الضمان على أسطر الفاتورة (WarrantyClaims).
     */
    public function warrantyClaim(WorkOrder $original, string $problem, ?int $userId = null): WorkOrder
    {
        if (! $original->isHome() || $original->warrantyItems()->isEmpty()) {
            throw ValidationException::withMessages(['problem' => __('انتهى ضمان هذا الأمر أو لم تصدر فاتورته بعد.')]);
        }
        if (WorkOrder::where('warranty_of_id', $original->id)->whereNotIn('status', ['delivered', 'cancelled'])->exists()) {
            throw ValidationException::withMessages(['problem' => __('لديك طلب ضمان مفتوح على هذا الأمر، وسنتواصل معك.')]);
        }
        $branch = $original->branch;

        return WorkOrder::create([
            'establishment_id' => $original->establishment_id, 'branch_id' => $branch->id, 'location_id' => $original->location_id, 'kind' => 'home',
            'source' => $userId ? null : 'store', 'warranty_of_id' => $original->id, 'user_id' => $userId,
            'number' => DocumentNumber::next($original->establishment_id, $branch->id, 'work_order', $branch->code),
            'party_id' => $original->party_id, 'customer_name' => $original->customer_name, 'customer_phone' => $original->customer_phone,
            'item' => $original->item, 'problem' => mb_substr(trim($problem), 0, 2000), 'intake' => $original->intake, 'technician_id' => $original->technician_id,
            'tasks' => [['type' => 'repair', 'text' => __('ضمان على أمر الشغل :number', ['number' => $original->number])]], 'status' => 'new',
        ]);
    }

    /** عند إنجاز أمر الضمان: مطالبة ضمان على كل سطر ما زال ضمانه ساريًا في فاتورة الأمر الأصلي */
    public static function recordClaims(WorkOrder $order, \App\Models\User $user): void
    {
        $original = $order->warrantyOf;
        if (! $original) {
            return;
        }
        $claims = app(WarrantyClaims::class);
        foreach ($original->warrantyItems() as $item) {
            $claims->record($item, ['issue' => mb_substr($order->problem, 0, 500), 'resolution' => 'repair', 'term' => 'continue',
                'notes' => mb_substr(trim(__('أمر الضمان :number', ['number' => $order->number]).($order->report ? ' — '.$order->report : '')), 0, 500)], $user);
        }
    }

    /** أيام الزيارة المتاحة (أربعة عشر يومًا) بأوقاتها: ['Y-m-d' => ['H:i' => المتبقي]] */
    public static function days(Location $center): array
    {
        $tz = config('app.display_timezone');
        $svc = app(AppointmentService::class);

        return collect(range(0, 13))->map(fn ($i) => CarbonImmutable::now($tz)->addDays($i)->toDateString())
            ->mapWithKeys(fn ($d) => [$d => $svc->slots($center, $d)])->filter()->all();
    }

    /** طلبات الزيارة المحجوزة في المركز اليوم (للوحة) */
    public static function todayCount(Location $center): int
    {
        $tz = config('app.display_timezone');

        return ServiceAppointment::where('location_id', $center->id)->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [now($tz)->startOfDay()->timezone(config('app.timezone')), now($tz)->endOfDay()->timezone(config('app.timezone'))])->count();
    }
}
