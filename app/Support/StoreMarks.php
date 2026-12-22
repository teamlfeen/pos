<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\OnlineStore;
use App\Models\ShippingCarrier;
use App\Models\StoreBadge;
use App\Services\OnlineOrderService;
use App\Shipping\Carriers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * شارات ذيل المتجر والعلامات التجارية (TAS-2962): صور الشارات وشعارات العلامات في التخزين الخاص (store-marks/<منشأة>)
 * وتُقدَّم من رابط المتجر، والعلامات المعروضة = علامات أصناف المتجر الظاهرة فيه، مرتبة كما رتبها التاجر.
 */
class StoreMarks
{
    public const LAYOUTS = ['strip' => 'شريط أفقي', 'grid' => 'شبكة'];

    public const PLACES = ['footer' => 'ذيل المتجر', 'home' => 'الصفحة الرئيسية', 'both' => 'الذيل والصفحة الرئيسية'];

    /** صورة شارة أو شعار علامة: WebP حتى 480 بكسل، وتبقى الشفافية */
    public static function store(int $establishmentId, UploadedFile $file): string
    {
        $path = 'store-marks/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, ProductImage::encode($file, 480, ProductImage::isTransparent($file)));

        return $path;
    }

    public static function delete(?string $path): void
    {
        $path && Storage::disk('local')->delete($path);
    }

    public static function url(OnlineStore $store, ?string $path): ?string
    {
        return $path ? StoreDomain::route('store.mark', [$store->slug, basename($path)]) : null;
    }

    /** مسار الملف لو كان صورة شارة لهذا المتجر أو شعار علامة لمنشأته */
    public static function find(OnlineStore $store, string $file): ?string
    {
        $like = 'store-marks/'.$store->establishment_id.'/'.$file;

        return StoreBadge::where('online_store_id', $store->id)->where('image', $like)->exists()
            || Brand::where('establishment_id', $store->establishment_id)->where('logo', $like)->exists() ? $like : null;
    }

    /** شارات التاجر الظاهرة بترتيبها */
    public static function badges(OnlineStore $store, bool $all = false): Collection
    {
        return StoreBadge::where('online_store_id', $store->id)->when(! $all, fn ($q) => $q->where('is_visible', true))->orderBy('sort')->orderBy('id')->get();
    }

    /** العلامات التي لها أصناف ظاهرة في المتجر (all = كل علامات المنشأة لشاشة الإعداد)، بترتيب التاجر ثم الاسم */
    public static function brands(OnlineStore $store, bool $all = false): Collection
    {
        $ids = OnlineOrderService::catalogQuery($store)->whereNotNull('brand_id')->distinct()->pluck('brand_id');

        return Brand::where('establishment_id', $store->establishment_id)
            ->when(! $all, fn ($q) => $q->where('in_store', true)->whereIn('id', $ids), fn ($q) => $q->withCount('products'))
            ->orderBy('sort')->orderBy('name')->get()
            ->each(fn (Brand $b) => $b->setAttribute('has_products', $ids->contains($b->id))->syncOriginalAttribute('has_products')); // لا يُحفظ مع الترتيب
    }

    /** إعداد قسم العلامات من تصميم الذيل: هل يظهر هنا ($place = footer|home) */
    public static function showsIn(array $footer, string $place): bool
    {
        $b = $footer['brands'];

        return $b['on'] && ($b['place'] === 'both' || $b['place'] === $place);
    }

    /** أيقونة الشارة (TAS-3776): الوضع في النافذة، والمخزَّن في store_badges.icon (null = auto) */
    public const BADGE_ICONS = ['auto' => 'تلقائية حسب نص الشارة', 'icon' => 'أيقونة من المكتبة', 'image' => 'صورة أرفعها', 'carrier' => 'شعار شركة شحن', 'pickup' => 'شعار نقطة الاستلام', 'none' => 'بلا أيقونة'];

    /** وضع الأيقونة للنافذة من الشارة المحفوظة */
    public static function iconMode(StoreBadge $b): string
    {
        return match (true) {
            (bool) $b->image => 'image',
            $b->icon === null => 'auto',
            in_array($b->icon, ['none', 'pickup'], true) => $b->icon,
            str_starts_with($b->icon, 'carrier:') => 'carrier',
            default => 'icon',
        };
    }

    /**
     * ما يظهر بجانب نص الشارة: {kind: image|logo|svg|none, src?, svg?, carrier?}.
     * الصورة المرفوعة أولًا، ثم اختيار التاجر، وإلا تلقائيًا: شركة شحن مذكورة في النص بشعارها (شركات المتجر أولًا)،
     * أو «استلام» بشعار نقطة الاستلام (وبدونه أيقونة متجر)، أو أقرب أيقونة من المكتبة لنص الشارة.
     */
    public static function visual(OnlineStore $store, StoreBadge $b): array
    {
        if ($b->image) {
            return ['kind' => 'image', 'src' => self::url($store, $b->image)];
        }
        $icon = $b->icon;
        if ($icon === null) {
            $text = trim($b->title.' '.$b->title_en);
            $icon = ($code = self::carrierIn($store, $text)) ? 'carrier:'.$code
                : (preg_match('/استلام|pick\s*-?up|collect/iu', $text) ? 'pickup' : IconLibrary::suggest($b->title));
        }

        return match (true) {
            $icon === null, $icon === 'none' => ['kind' => 'none'],
            $icon === 'pickup' => ($logo = $store->pickupLogo()) ? ['kind' => 'logo', 'src' => $logo] : ['kind' => 'svg', 'svg' => IconLibrary::svg('t-building-store', 'size-7 shrink-0')],
            str_starts_with($icon, 'carrier:') => ($logo = Carriers::localLogo(substr($icon, 8))) ? ['kind' => 'logo', 'src' => $logo, 'carrier' => substr($icon, 8)] : ['kind' => 'svg', 'svg' => IconLibrary::svg('t-truck-delivery', 'size-7 shrink-0')],
            IconLibrary::has($icon) => ['kind' => 'svg', 'svg' => IconLibrary::svg($icon, 'size-7 shrink-0')],
            default => ['kind' => 'none'],
        };
    }

    /** شركة الشحن المذكورة في النص: من شركات المتجر المفعّلة أولًا، ثم كل الشركات المعروفة */
    public static function carrierIn(OnlineStore $store, string $text): ?string
    {
        $key = 'store-marks.carriers.'.$store->id; // مرة لكل طلب
        $own = request()->attributes->get($key) ?? tap(ShippingCarrier::where('online_store_id', $store->id)->where('is_active', true)->pluck('code')->all(), fn ($c) => request()->attributes->set($key, $c));
        foreach ([...array_intersect($own, array_keys(Carriers::MATCH)), ...array_keys(Carriers::MATCH)] as $code) {
            if (Carriers::matches($code, $text)) {
                return $code;
            }
        }

        return null;
    }

    /** شركات الشحن التي لها شعار للاختيار في النافذة: الرمز ← الاسم */
    public static function carrierChoices(): array
    {
        return collect(array_keys(Carriers::MATCH))->filter(fn ($c) => Carriers::localLogo($c))->mapWithKeys(fn ($c) => [$c => __(Carriers::name($c))])->all();
    }

    public const BADGE_FIELDS = ['image', 'icon', 'title', 'title_en', 'subtitle', 'subtitle_en', 'link', 'sort', 'is_visible'];

    public const BRAND_FIELDS = ['name_en', 'logo', 'in_store', 'sort'];

    /** لقطة الشارات والعلامات وإعداد القسم (لتعديلات المساعد الذكي والتراجع عنها) */
    public static function snapshot(OnlineStore $store): array
    {
        return [
            'badges' => StoreBadge::where('online_store_id', $store->id)->orderBy('id')->get()
                ->map(fn ($b) => ['id' => $b->id] + $b->only(self::BADGE_FIELDS))->all(),
            'brands' => Brand::where('establishment_id', $store->establishment_id)->orderBy('id')->get()
                ->mapWithKeys(fn ($b) => [(string) $b->id => $b->only(self::BRAND_FIELDS)])->all(),
            'section' => $store->design['footer']['brands'] ?? null,
        ];
    }

    /** يكتب لقطة: الشارات كما فيها (المحذوف يُحذف والناقص يُعاد بالمعرّف نفسه)، وحقول العلامات، وإعداد القسم */
    public static function restore(OnlineStore $store, ?array $state): void
    {
        $badges = collect($state['badges'] ?? []);
        StoreBadge::where('online_store_id', $store->id)->whereNotIn('id', $badges->pluck('id')->all() ?: [0])->delete();
        foreach ($badges as $b) {
            (StoreBadge::find($b['id']) ?? new StoreBadge)->forceFill(['id' => $b['id'], 'online_store_id' => $store->id] + array_intersect_key($b, array_flip(self::BADGE_FIELDS)))->save();
        }
        foreach ((array) ($state['brands'] ?? []) as $id => $attrs) {
            Brand::where('establishment_id', $store->establishment_id)->whereKey((int) $id)->first()?->forceFill(array_intersect_key((array) $attrs, array_flip(self::BRAND_FIELDS)))->save();
        }
        $design = (array) $store->design;
        if (($state['section'] ?? null) === null) {
            unset($design['footer']['brands']);
        } else {
            $design['footer'] = array_merge((array) ($design['footer'] ?? []), ['brands' => $state['section']]);
        }
        $store->forceFill(['design' => $design])->save();
    }

    /** نقل عنصر خطوة للأعلى أو الأسفل في ترتيبه (يعيد ترقيم الكل) */
    public static function move(Collection $items, int $id, int $dir): void
    {
        $list = $items->values();
        $i = $list->search(fn ($x) => $x->id === $id);
        $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= $list->count()) {
            return;
        }
        [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        foreach ($list as $n => $x) {
            (int) $x->sort === $n || $x->forceFill(['sort' => $n])->save();
        }
    }
}
