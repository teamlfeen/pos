<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DiningFloor;
use App\Models\DiningSection;
use App\Models\DiningTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تنظيم صالة المطعم (TAS-3616): طوابق فيها أقسام فيها طاولات. الطاولات لفرع فيه صالة فقط
 * (نشاط مطعم وليس سحابيًا)، ولكل طاولة سعة من أقل عدد إلى أكثر عدد، ونوع (عائلات، أفراد، مختلط) يُورث من القسم.
 */
class DiningLayout
{
    /** المفاتيح نفسها التي يختارها الزبون في «نوع الجلوس» بالمنيو، والمختلط يصلح للنوعين (مفتاحه يميّزه عن نوع الخريطة «مختلط» = Hybrid، ويُعرض «مختلط» من ar.json) */
    public const KINDS = ['families' => 'عائلات', 'individuals' => 'أفراد', 'mixed' => 'مختلط: عائلات وأفراد'];

    public const SHAPES = ['square' => 'مربعة', 'round' => 'دائرية', 'rect' => 'مستطيلة', 'booth' => 'جلسة أرضية أو كنبة'];

    /** الفرع فيه صالة: نشاطه مطعم، وليس مطبخًا سحابيًا بلا محل */
    public static function hasDining(Branch $branch): bool
    {
        return RestaurantOrders::branchOn($branch) && ! $branch->isCloud();
    }

    /** فروع المنشأة التي فيها صالة (للقائمة وصفحة الطاولات) */
    public static function branches(int $establishmentId): Builder
    {
        return Branch::query()->where('establishment_id', $establishmentId)->where('site_type', '!=', 'cloud')
            ->whereHas('activity', fn ($q) => $q->where(['mode' => 'restaurant', 'is_active' => true]));
    }

    public static function kindLabel(?string $kind): string
    {
        return __(self::KINDS[$kind] ?? self::KINDS['mixed']);
    }

    /** طابق وقسم افتراضيان للفرع الذي ليس فيه شيء بعد، فلا تبقى طاولة بلا مكان */
    public static function ensure(Branch $branch): DiningSection
    {
        $floor = DiningFloor::query()->where('branch_id', $branch->id)->orderBy('sort')->orderBy('id')->first()
            ?? DiningFloor::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'name' => 'الطابق الأرضي', 'name_en' => 'Ground floor', 'sort' => 1]);

        return DiningSection::query()->where('dining_floor_id', $floor->id)->orderBy('sort')->orderBy('id')->first()
            ?? DiningSection::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'dining_floor_id' => $floor->id,
                'name' => 'الصالة', 'name_en' => 'Main hall', 'kind' => 'mixed', 'sort' => 1]);
    }

    /**
     * إنشاء جماعي: «T» من 11 إلى 20 = T11…T20 (والبادئة العربية بمسافة: «طاولة 11»). الاسم الموجود في الفرع يُتخطى.
     *
     * @return array{0: int, 1: list<string>} عدد المنشأ، والأسماء المتخطاة
     */
    public static function bulk(DiningSection $section, string $prefix, int $from, int $to, array $attrs): array
    {
        $prefix = trim($prefix);
        $glue = $prefix === '' || preg_match('/[A-Za-z0-9#\-_.]$/', $prefix) ? '' : ' ';
        $taken = DiningTable::query()->where('branch_id', $section->branch_id)->pluck('name')->all();
        $sort = (int) DiningTable::query()->where('branch_id', $section->branch_id)->max('sort');
        $made = 0;
        $skipped = [];
        DB::transaction(function () use ($section, $prefix, $glue, $from, $to, $attrs, $taken, &$sort, &$made, &$skipped) {
            foreach (range($from, $to) as $n) {
                $name = $prefix.$glue.$n;
                if (in_array($name, $taken, true)) {
                    $skipped[] = $name;

                    continue;
                }
                DiningTable::create(self::placeAttrs($section) + ['name' => $name, 'sort' => ++$sort] + $attrs);
                $made++;
            }
        });

        return [$made, $skipped];
    }

    /** حقول المكان للطاولة في القسم */
    public static function placeAttrs(DiningSection $section): array
    {
        return ['establishment_id' => $section->establishment_id, 'branch_id' => $section->branch_id,
            'dining_floor_id' => $section->dining_floor_id, 'dining_section_id' => $section->id];
    }

    /** الطاولات الفعّالة في فرع بمكانها، مرتبة بالطابق ثم القسم ثم الطاولة (والجلسات والغرف معها، كل وحدة بنوعها) */
    public static function tables(Branch $branch): Collection
    {
        return DiningTable::with('floor', 'section')->where(['dining_tables.branch_id' => $branch->id, 'dining_tables.is_active' => true])
            ->whereIn('dining_tables.unit_type', Seating::listTypes($branch)) // وحدات الطرق المنظمة المفعّلة فقط (TAS-3703)
            ->leftJoin('dining_floors as df', 'df.id', '=', 'dining_tables.dining_floor_id')
            ->leftJoin('dining_sections as ds', 'ds.id', '=', 'dining_tables.dining_section_id')
            ->where(fn ($q) => $q->whereNull('df.id')->orWhere('df.is_active', true))
            ->where(fn ($q) => $q->whereNull('ds.id')->orWhere('ds.is_active', true))
            ->orderBy('df.sort')->orderBy('df.id')->orderBy('ds.sort')->orderBy('ds.id')->orderBy('dining_tables.sort')->orderBy('dining_tables.id')
            ->select('dining_tables.*')->get();
    }

    /** بيانات الطاولة لنقطة البيع وتطبيق النادل والمنيو */
    public static function payload(DiningTable $t): array
    {
        return ['id' => $t->id, 'name' => $t->name, 'unit_type' => $t->unit_type ?: 'table', 'unit' => Seating::unit($t->branch, $t->unit_type), 'area' => $t->section?->label(), 'seats' => (int) $t->seats, 'min_seats' => $t->min_seats ? (int) $t->min_seats : null,
            'kind' => $t->effectiveKind(), 'shape' => $t->shape, 'open' => (bool) $t->open_seating,
            'floor_id' => $t->dining_floor_id, 'floor' => $t->floor?->label(), 'section_id' => $t->dining_section_id, 'section' => $t->section?->label(), 'section_kind' => $t->section?->kind ?: 'mixed'];
    }

    /** الطاولة تناسب العدد والنوع: السعة تتسع للعدد، والنوع مطابق أو مختلط */
    public static function fits(array $t, ?int $guests, ?string $kind): bool
    {
        // المنطقة بلا ترقيم بلا سعة (0) تسع أي عدد (TAS-3937)
        return (! $guests || (! empty($t['open']) && ! $t['seats']) || ($guests <= $t['seats'] && $guests >= ($t['min_seats'] ?? 1)))
            && (! $kind || $t['kind'] === 'mixed' || $t['kind'] === $kind);
    }

    /**
     * أنسب طاولة لعدد الأشخاص ونوعهم: المطابقة في النوع قبل المختلطة، ثم الأقل مقاعد زائدة، ثم ترتيبها.
     *
     * @param  list<array>  $tables  من payload()
     */
    public static function suggest(array $tables, ?int $guests, ?string $kind, array $busy = []): ?array
    {
        $fit = array_values(array_filter($tables, fn ($t) => ! in_array($t['id'], $busy, true) && self::fits($t, $guests, $kind)));
        usort($fit, fn ($a, $b) => [(int) ($kind && $a['kind'] !== $kind), $a['seats']] <=> [(int) ($kind && $b['kind'] !== $kind), $b['seats']]);

        return $fit[0] ?? null;
    }
}
