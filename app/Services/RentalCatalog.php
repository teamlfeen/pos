<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\RentalContractLine;
use App\Models\RentalItem;
use App\Models\RentalUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * معدات الإيجار أصناف في المخزون (TAS-3019): بطاقة الصنف (products.rental = rent|both) مصدر الاسم والصور والوصف
 * والمواصفات والتصنيف، وإعداد الإيجار (rental_items) يُحفظ من قسم «الإيجار» فيها أو من صفحة المعدات، والاسمان متزامنان.
 */
class RentalCatalog
{
    public const MODES = ['rent' => 'إيجار فقط', 'both' => 'بيع وإيجار'];

    /** بطاقة الصنف للمعدة: تُنشأ للمعدة القديمة أو المضافة من صفحة المعدات، وتأخذ اسمها وتصنيفها (وملاحظاتها وصفًا أول مرة، فقد كانت تظهر للعميل في المنيو) */
    public static function card(RentalItem $item): Product
    {
        $cat = self::category($item->establishment_id, $item->category);
        $p = $item->card_product_id ? Product::withTemplates()->withTrashed()->find($item->card_product_id) : null;
        if (! $p) {
            $p = Product::create(['establishment_id' => $item->establishment_id, 'sku' => Product::nextSku($item->establishment_id), 'name' => $item->name, 'name_en' => $item->name_en,
                'category_id' => $cat?->id, 'type' => 'service', 'rental' => 'rent', 'description' => $item->notes, 'price' => 0, 'cost' => 0, 'is_active' => true, 'is_sellable' => false, 'is_purchasable' => false]);
            $item->forceFill(['card_product_id' => $p->id])->saveQuietly();

            return $p;
        }
        $p->trashed() && $p->restore();
        $p->fill(['name' => $item->name, 'name_en' => $item->name_en, 'category_id' => $cat?->id ?? $p->category_id, 'rental' => $p->rental ?: 'rent'])->isDirty() && $p->save();

        return $p;
    }

    private static function category(int $estId, ?string $name): ?Category
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return Category::where('establishment_id', $estId)->where('name', $name)->first()
            ?? Category::create(['establishment_id' => $estId, 'name' => $name]);
    }

    /**
     * قسم «الإيجار» في بطاقة الصنف: يُنشئ إعداد الإيجار أو يحدّثه بأسعاره وقطعه وملحقاته، وإلغاؤه يوقف المعدة (عقودها تبقى).
     * الحقول ببادئة rental_ (rental، rental_rate_day، rental_serials…).
     */
    public function fromProduct(Request $request, Product $product): void
    {
        $item = RentalItem::where('card_product_id', $product->id)->first();
        if (! $request->has('rental_form') || $product->has_variants || $product->parent_id) {
            // الاسم والتصنيف من البطاقة دائمًا، ولو حُفظت من نافذة بلا قسم الإيجار
            $item?->update(['name' => $product->name, 'name_en' => $product->name_en, 'category' => $product->category?->name]);

            return;
        }
        $mode = $request->input('rental');
        if (! isset(self::MODES[$mode])) {
            $mode = null;
        }
        $product->forceFill(['rental' => $mode])->save();
        if ($mode === null) {
            $item?->update(['is_active' => false]);

            return;
        }
        $in = collect($request->all())->filter(fn ($v, $k) => str_starts_with($k, 'rental_'))->mapWithKeys(fn ($v, $k) => [substr($k, 7) => $v])->all();
        $in = ['name' => $product->name, 'name_en' => $product->name_en, 'category' => $product->category?->name, 'is_active' => $product->is_active] + $in;
        [$data, $serials] = self::data($in, $item, 'rental_');
        $item = $item ? tap($item)->update($data) : RentalItem::create($data + ['establishment_id' => $product->establishment_id, 'card_product_id' => $product->id]);
        self::syncUnits($item, $serials, (array) ($in['unit_status'] ?? []));
        self::syncAccessories($item, $in['accessories'] ?? []);
        app(Rentals::class)->productFor($item);
    }

    /** الملحقات المقترحة: معدات أخرى من المنشأة نفسها بالترتيب المختار (حتى 12) */
    public static function syncAccessories(RentalItem $item, mixed $ids): void
    {
        $ids = collect(is_array($ids) ? $ids : [])->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0 && $v !== $item->id)->unique()->take(12)->values();
        $valid = RentalItem::where('establishment_id', $item->establishment_id)->whereIn('id', $ids)->pluck('id')->all();
        $item->accessories()->sync($ids->filter(fn ($id) => in_array($id, $valid, true))->values()->mapWithKeys(fn ($id, $i) => [$id => ['sort' => $i]])->all());
    }

    /**
     * التحقق من إعداد المعدة وتجهيزه: الاسم والأسعار (الأساسية ووحدات المدة التي يعرّفها التاجر) والتأمين والقطع.
     * $prefix لمفاتيح الأخطاء حين تأتي الحقول من بطاقة الصنف.
     *
     * @return array{0: array, 1: ?array}
     */
    public static function data(array $in, ?RentalItem $item, string $prefix = ''): array
    {
        $v = Validator::make($in, [
            'name' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'tracking' => ['required', Rule::in(array_keys(RentalItem::TRACKING))],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'serials' => ['nullable', 'string', 'max:20000'],
            'rate_hour' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_day' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_week' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_month' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'replacement_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'custom_rates' => ['nullable', 'array', 'max:12'],
            'custom_rates.*.key' => ['nullable', 'string', 'regex:/^x\d{1,3}$/'],
            'custom_rates.*.name' => ['nullable', 'string', 'max:40'],
            'custom_rates.*.name_en' => ['nullable', 'string', 'max:40'],
            'custom_rates.*.count' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'custom_rates.*.per' => ['nullable', Rule::in(['hour', 'day'])],
            'custom_rates.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        if ($v->fails()) {
            throw ValidationException::withMessages(collect($v->errors()->messages())->mapWithKeys(fn ($m, $k) => [$prefix.$k => $m])->all());
        }
        $d = $v->validated();
        $fail = fn (string $k, string $msg) => throw ValidationException::withMessages([$prefix.$k => $msg]);
        // وحدات المدة التي يعرّفها التاجر (TAS-3004): الاسم والمدة (عدد ساعات أو أيام) والسعر، ومفتاح ثابت x1، x2… يبقى مع التعديل
        $custom = [];
        $used = collect($d['custom_rates'] ?? [])->pluck('key')->filter()->map(fn ($k) => (int) substr($k, 1));
        $next = max(0, (int) $used->max(), (int) collect($item?->custom_rates ?? [])->map(fn ($r) => (int) substr($r['key'] ?? 'x0', 1))->max());
        foreach (array_values($d['custom_rates'] ?? []) as $i => $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '' && empty($r['price'])) {
                continue;
            }
            if ($name === '' || (int) ($r['count'] ?? 0) < 1 || (float) ($r['price'] ?? 0) <= 0) {
                $fail('custom_rates.'.$i.'.name', __('أكمل وحدة المدة: الاسم والمدة والسعر.'));
            }
            $hours = (int) $r['count'] * (($r['per'] ?? 'hour') === 'day' ? 24 : 1);
            if ($hours > 24 * 366) {
                $fail('custom_rates.'.$i.'.count', __('أطول وحدة مدة سنة.'));
            }
            $custom[] = ['key' => $r['key'] ?? 'x'.(++$next), 'name' => mb_substr($name, 0, 40), 'name_en' => filled($r['name_en'] ?? null) ? mb_substr(trim($r['name_en']), 0, 40) : null,
                'hours' => $hours, 'price' => round((float) $r['price'], 2)];
        }
        if (! $custom && ! collect(array_keys(RentalItem::PERIODS))->contains(fn ($p) => (float) ($d['rate_'.$p] ?? 0) > 0)) {
            $fail('rate_day', __('اكتب سعرًا واحدًا على الأقل (ساعة أو يوم أو أسبوع أو شهر أو وحدة تعرّفها).'));
        }
        $serials = null;
        if ($d['tracking'] === 'serial') {
            $serials = collect(preg_split('/[\r\n,،]+/u', (string) ($d['serials'] ?? '')))->map(fn ($s) => mb_substr(trim($s), 0, 80))->filter()->unique()->values()->all();
            if (! $serials) {
                $fail('serials', __('اكتب الأرقام التسلسلية للقطع (رقم في كل سطر).'));
            }
        }
        $data = collect($d)->except(['serials', 'custom_rates'])->all();
        $data['custom_rates'] = $custom ?: null;
        foreach (['rate_hour', 'rate_day', 'rate_week', 'rate_month', 'replacement_value'] as $k) {
            $data[$k] = isset($d[$k]) && (float) $d[$k] > 0 ? round((float) $d[$k], 2) : null;
        }
        $data['deposit'] = round((float) ($d['deposit'] ?? 0), 2);
        $data['quantity'] = $serials !== null ? count($serials) : (int) ($d['quantity'] ?? 1);
        $data['is_active'] = filter_var($in['is_active'] ?? ($item?->is_active ?? true), FILTER_VALIDATE_BOOL);

        return [$data, $serials];
    }

    /** القطع التسلسلية: تُضاف الجديدة، والمحذوفة من القائمة تُحذف إن لم تُستخدم في عقد وإلا تخرج من الخدمة */
    public static function syncUnits(RentalItem $item, ?array $serials, array $statuses = []): void
    {
        if ($serials === null) {
            return;
        }
        $existing = $item->units()->get()->keyBy('serial');
        foreach ($serials as $s) {
            $unit = $existing[$s] ?? $item->units()->create(['serial' => $s]);
            $st = $statuses[$unit->id] ?? null;
            if (isset(RentalUnit::STATUSES[$st]) && $unit->status !== $st) {
                $unit->update(['status' => $st]);
            } elseif (isset($existing[$s]) && $unit->status === 'retired' && $st === null) {
                $unit->update(['status' => 'available']); // أُعيد إلى القائمة
            }
        }
        // toBase(): ‏except في مجموعة Eloquent يستبعد بأرقام السجلات لا بالمفاتيح، فكانت كل القطع القديمة تُحذف عند التعديل
        foreach ($existing->toBase()->except($serials) as $gone) {
            RentalContractLine::where('rental_unit_id', $gone->id)->exists() ? $gone->update(['status' => 'retired']) : $gone->delete();
        }
    }

    /** بيانات المعدة للمنيو ونقطة التأجير: الصورة والمعرض والوصف والمواصفات بلغة العرض، والملحقات المقترحة */
    public static function details(RentalItem $item): array
    {
        $p = $item->card;

        return [
            'image' => $p?->thumbUrl() ?? $p?->imageUrl(),
            'gallery' => $p ? $p->galleryUrls() : [],
            'description' => $p?->descriptionLabel(),
            'specs' => $p ? collect(Product::localizedSpecs($p->specs))->map(fn ($v, $k) => [$k, $v])->values()->all() : [],
            'accessories' => $item->relationLoaded('accessories') ? $item->accessories->where('is_active', true)->pluck('id')->values()->all() : [], // المتاح منها يحدده العرض
        ];
    }
}
