<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\StoreBanner;
use App\Models\StorePage;
use App\Support\StoreDomain;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** البنرات الإعلانية في المتجر (TAS-2838): ما يظهر في كل مكان، ووجهة النقر، والعدّادات */
class StoreBanners
{
    /** البنرات الظاهرة الآن في مكان ما؛ $cats = معرّفات القسم الحالي وآبائه العامة (بنر بقسم يظهر في القسم وفروعه، وبلا قسم في كل مكان) */
    public static function live(OnlineStore $store, string $placement, array $cats = []): Collection
    {
        $now = now('Asia/Riyadh')->format('Y-m-d H:i');

        return StoreBanner::with('category:id,public_id')
            ->where(['online_store_id' => $store->id, 'placement' => $placement, 'is_active' => true])
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (StoreBanner $b) => $b->state($now) === 'active')
            ->filter(fn (StoreBanner $b) => ! $b->category_id || in_array($b->category?->public_id, $cats, true))
            // إعلان الشراء المسبق يختفي حين يصل المنتج (TAS-2878)
            ->filter(fn (StoreBanner $b) => $b->kind !== 'preorder' || (($p = Product::withTemplates()->with('parent')->find($b->target_id)) && Preorders::on($p)))
            ->values();
    }

    /** وجهة النقر؛ المحذوف أو الموقوف يرجع إلى الرئيسية */
    public static function target(OnlineStore $store, StoreBanner $banner): string
    {
        $estId = $store->establishment_id;
        $url = match ($banner->target_type) {
            'product' => ($p = OnlineOrderService::catalogQuery($store)->find($banner->target_id)) ? StoreDomain::route('store.product', [$store->slug, $p->public_id]) : null,
            'category' => ($c = Category::where('establishment_id', $estId)->find($banner->target_id)) ? StoreDomain::route('store.products', [$store->slug, 'c' => $c->public_id]) : null,
            'promotion' => Promotion::where('establishment_id', $estId)->whereKey($banner->target_id)->exists() ? StoreDomain::route('store.products', [$store->slug, 'promo' => $banner->target_id]) : null,
            'page' => ($pg = StorePage::where(['online_store_id' => $store->id, 'is_active' => true])->find($banner->target_id)) ? $pg->url($store) : null,
            'url' => $banner->target_url,
            default => null,
        };

        return $url ?: $store->url();
    }

    /** خيارات منتقي الوجهة في نافذة البنر */
    public static function options(OnlineStore $store): array
    {
        $estId = $store->establishment_id;

        return [
            'product' => OnlineOrderService::catalogQuery($store)->with('parent')->orderBy('name')->get()
                ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->parent ? $p->parent->name.' — '.$p->variantLabel() : $p->name])->all(),
            'category' => Category::where('establishment_id', $estId)->orderBy('name')->get()->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->label()])->all(),
            'promotion' => Promotion::where('establishment_id', $estId)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Promotion $p) => ['id' => $p->id, 'name' => $p->name.($p->code ? ' ('.$p->code.')' : '')])->all(),
            'page' => StorePage::where('online_store_id', $store->id)->orderBy('title')->get()->map(fn (StorePage $p) => ['id' => $p->id, 'name' => $p->title])->all(),
            // منتجات الشراء المسبق لإعلانه (TAS-2878)
            'preorder' => OnlineOrderService::catalogQuery($store)->with('parent')->orderBy('name')->get()->filter(fn (Product $p) => Preorders::on($p))
                ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->parent ? $p->parent->name.' — '.$p->variantLabel() : $p->name])->values()->all(),
        ];
    }

    /** هل الوجهة من هذا المتجر؟ (تحقق الحفظ) */
    public static function validTarget(OnlineStore $store, string $type, ?int $id): bool
    {
        if (in_array($type, ['none', 'url'], true)) {
            return true;
        }
        if (! $id) {
            return false;
        }

        return collect(self::options($store)[$type] ?? [])->contains('id', $id);
    }

    /** عدّاد الظهور: قائمة معرّفات عامة من الصفحة (مرة لكل جلسة لكل بنر، يمنعها المتصفح) */
    public static function seen(OnlineStore $store, array $ids): int
    {
        $ids = array_slice(array_unique(array_filter($ids, 'is_string')), 0, 20);

        return $ids ? StoreBanner::where('online_store_id', $store->id)->whereIn('public_id', $ids)->update(['impressions' => DB::raw('impressions + 1')]) : 0;
    }

    public static function clicked(StoreBanner $banner): void
    {
        StoreBanner::whereKey($banner->id)->update(['clicks' => DB::raw('clicks + 1')]);
    }
}
