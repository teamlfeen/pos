<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\TableRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * الطلب من المنيو الإلكتروني (قائمة الفرع /m/{token}): التاجر يفعّل لكل فرع طرق الطلب بشروطها (branches.menu_ordering)،
 * والزبون يختار الطريقة أولًا ثم الأصناف. الطلب يُحفظ طلبًا معلّقًا (table_requests بنوعه وبيانات الزبون) ولا يصل المطبخ
 * قبل أن يؤكده الكاشير، لأنه غير مدفوع ومن رابط عام. التأكيد يفتح طلب مطعم بنوعه (والمحلي بطاولة يُضاف إلى طلبها).
 */
class MenuOrdering
{
    /** الطرق بترتيب عرضها للزبون: من السيارة استلام ببيانات المركبة */
    public const METHODS = [
        'dine_in' => 'محلي داخل المطعم',
        'pickup' => 'استلام من المحل',
        'curbside' => 'استلام من السيارة',
        'delivery' => 'توصيل',
    ];

    /** نوع طلب المطعم لكل طريقة */
    public const SERVICE = ['dine_in' => 'dine_in', 'pickup' => 'pickup', 'curbside' => 'pickup', 'delivery' => 'delivery'];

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

        return [
            'dine_in' => ['on' => (bool) $get('dine_in', 'on', false), 'minutes' => (int) $get('dine_in', 'minutes', 15)],
            'pickup' => ['on' => (bool) $get('pickup', 'on', false), 'minutes' => (int) $get('pickup', 'minutes', 20), 'schedule' => (bool) $get('pickup', 'schedule', true)],
            'curbside' => ['on' => (bool) $get('curbside', 'on', false), 'minutes' => (int) $get('curbside', 'minutes', 20)],
            'delivery' => [
                'on' => (bool) $get('delivery', 'on', false), 'minutes' => (int) $get('delivery', 'minutes', 45),
                'fee' => (float) $get('delivery', 'fee', 0), 'min' => (float) $get('delivery', 'min', 0), 'area' => $get('delivery', 'area', null),
            ],
        ];
    }

    /** @return list<string> الطرق المفعّلة (فارغة = المنيو للعرض فقط) */
    public static function enabled(Branch $branch): array
    {
        if (! RestaurantOrders::branchOn($branch)) {
            return [];
        }

        return array_keys(array_filter(self::settings($branch), fn ($m) => $m['on']));
    }

    /** قواعد التحقق لنموذج الإعدادات (الحقول بأسماء ordering[method][key]) */
    public static function rules(): array
    {
        $r = [];
        foreach (array_keys(self::METHODS) as $m) {
            $r["ordering.$m.on"] = ['nullable', 'boolean'];
            $r["ordering.$m.minutes"] = ['nullable', 'integer', 'min:0', 'max:240'];
        }

        return $r + [
            'ordering.pickup.schedule' => ['nullable', 'boolean'],
            'ordering.delivery.fee' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'ordering.delivery.min' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'ordering.delivery.area' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** يحفظ ما أرسله النموذج (الحقول الغائبة = الافتراضي) */
    public static function save(Branch $branch, array $in): void
    {
        $cur = self::settings($branch);
        $out = [];
        foreach ($cur as $m => $def) {
            $v = (array) ($in[$m] ?? []);
            $out[$m] = ['on' => (bool) ($v['on'] ?? false), 'minutes' => (int) ($v['minutes'] ?? $def['minutes'])];
        }
        $out['pickup']['schedule'] = (bool) ($in['pickup']['schedule'] ?? false);
        $out['delivery'] += [
            'fee' => round((float) ($in['delivery']['fee'] ?? 0), 2), 'min' => round((float) ($in['delivery']['min'] ?? 0), 2),
            'area' => trim((string) ($in['delivery']['area'] ?? '')) ?: null,
        ];
        $branch->forceFill(['menu_ordering' => $out])->save();
    }

    /** للصفحة العامة: الطرق المفعّلة بعناوينها وشروطها، وطاولات الفرع للطلب المحلي */
    public static function forMenu(Branch $branch): array
    {
        $s = self::settings($branch);
        $methods = [];
        foreach (self::enabled($branch) as $m) {
            $methods[$m] = ['label' => __(self::METHODS[$m]), 'minutes' => $s[$m]['minutes']] + Arr::only($s[$m], ['fee', 'min', 'area', 'schedule']);
        }

        return [
            'methods' => $methods,
            'tables' => isset($methods['dine_in']) ? DiningTable::query()->where(['branch_id' => $branch->id, 'is_active' => true])->orderBy('sort')->orderBy('id')
                ->get(['id', 'name', 'area'])->map(fn ($t) => ['id' => $t->id, 'name' => \App\Http\Controllers\TableMenuController::tableName($t), 'area' => $t->area ? __($t->area) : null])->all() : [],
        ];
    }

    /** قواعد طلب الزبون */
    public static function orderRules(array $methods): array
    {
        return [
            'method' => ['required', 'in:'.implode(',', $methods)],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.modifiers' => ['nullable', 'array', 'max:20'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required_unless:method,dine_in', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
            'table_id' => ['nullable', 'integer'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:50'],
            'time' => ['nullable', 'string', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'car' => ['required_if:method,curbside', 'nullable', 'array'],
            'car.model' => ['required_if:method,curbside', 'nullable', 'string', 'max:40'],
            'car.color' => ['required_if:method,curbside', 'nullable', 'string', 'max:20'],
            'car.plate' => ['required_if:method,curbside', 'nullable', 'string', 'max:20'],
            'spot' => ['nullable', 'string', 'max:40'],
            'address' => ['required_if:method,delivery', 'nullable', 'string', 'max:300'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    public static function orderAttributes(): array
    {
        return [
            'method' => __('طريقة الطلب'), 'items' => __('الأصناف'), 'name' => __('الاسم'), 'phone' => __('الجوال'), 'table_id' => __('الطاولة'),
            'guests' => __('عدد الأشخاص'), 'time' => __('وقت الاستلام'), 'car.model' => __('نوع السيارة'), 'car.color' => __('اللون'),
            'car.plate' => __('رقم اللوحة'), 'spot' => __('موقع الوقوف'), 'address' => __('العنوان'), 'notes' => __('الملاحظة'),
        ];
    }

    /** طلب الزبون من المنيو: يُتحقق من الأصناف والنفاد والحد الأدنى، ويُحفظ معلّقًا ويُبلَّغ الكاشير */
    public function order(Branch $branch, array $data): TableRequest
    {
        $method = $data['method'];
        $s = self::settings($branch)[$method];
        BranchMenu::assertOpen($branch);
        $phone = isset($data['phone']) ? preg_replace('/\s+/', '', $data['phone']) : null;
        if ($phone && TableRequest::query()->where(['branch_id' => $branch->id, 'kind' => 'order', 'status' => 'pending'])->whereNotNull('service')
            ->where('contact->phone', $phone)->count() >= self::MAX_PENDING) {
            throw ValidationException::withMessages(['phone' => __('لديك طلبات بانتظار التأكيد. انتظر قليلًا أو اتصل بالمطعم.')]);
        }
        $table = null;
        if ($method === 'dine_in' && ! empty($data['table_id'])) {
            $table = DiningTable::query()->where(['branch_id' => $branch->id, 'is_active' => true])->find((int) $data['table_id'])
                ?? throw ValidationException::withMessages(['table_id' => __('الطاولة غير موجودة. اخترها من القائمة.')]);
        }
        [$items, $total] = $this->requests->lines($branch, $data['items']);
        $fee = 0.0;
        if ($method === 'delivery') {
            if ($s['min'] > 0 && $total < $s['min']) {
                throw ValidationException::withMessages(['items' => __('الحد الأدنى لطلب التوصيل :min ⃁.', ['min' => number_format($s['min'], 2)])]);
            }
            $fee = $s['fee'];
        }
        $time = $method === 'pickup' && $s['schedule'] && ! empty($data['time']) ? $data['time'] : null;
        $car = $method === 'curbside' ? implode(' — ', array_filter([trim($data['car']['model']), trim($data['car']['color']), __('لوحة :p', ['p' => trim($data['car']['plate'])])])) : null;
        $map = $method === 'delivery' && isset($data['lat'], $data['lng']) ? 'https://maps.google.com/?q='.round((float) $data['lat'], 6).','.round((float) $data['lng'], 6) : null;
        $contact = array_filter([
            'name' => trim($data['name']), 'phone' => $phone, 'time' => $time, 'car' => $car,
            'spot' => $method === 'curbside' ? (trim((string) ($data['spot'] ?? '')) ?: null) : null,
            'address' => $method === 'delivery' ? trim($data['address']) : null, 'map' => $map, 'fee' => $fee ?: null,
        ], fn ($v) => $v !== null && $v !== '');

        $req = TableRequest::create([
            'establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'dining_table_id' => $table?->id, 'kind' => 'order', 'service' => $method,
            'items' => $items, 'total' => round($total + $fee, 2), 'guests' => $method === 'dine_in' ? ($data['guests'] ?? null) : null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null, 'contact' => $contact,
        ]);
        $what = implode(__('، '), array_map(fn ($i) => $i['quantity'].' × '.$i['name'], array_slice($items, 0, 4))).(count($items) > 4 ? '…' : '');
        $this->requests->announce($req, __('طلب :m من المنيو: :name', ['m' => __(self::METHODS[$method]), 'name' => $contact['name']]), $what);

        return $req;
    }

    /** نص الطريقة والزبون للكاشير والمطبخ: «استلام من السيارة — أحمد — 05… — تويوتا — أبيض — لوحة …» */
    public static function line(TableRequest $r): string
    {
        $c = (array) $r->contact;
        $time = ($c['time'] ?? null) ? __('الاستلام :time', ['time' => $c['time']]) : null;
        $spot = ($c['spot'] ?? null) ? __('الموقف: :s', ['s' => $c['spot']]) : null;

        return collect([$c['name'] ?? null, $c['phone'] ?? null, $c['car'] ?? null, $spot, $c['address'] ?? null, $time])->filter()->implode(' — ');
    }
}
