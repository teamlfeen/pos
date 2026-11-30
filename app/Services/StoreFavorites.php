<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\StoreFavorite;

/**
 * مفضلة عميل المتجر (TAS-2776): لكل متجر ولكل عميل. الصنف المحفوظ هو الصنف الرئيسي (قالب المتغيرات أو الصنف المفرد)
 * بمعرّفه العام. الزائر يحفظها على جهازه، وتُدمج في حسابه عند الدخول (sync).
 */
class StoreFavorites
{
    public const MAX = 200;

    /** المعرّفات العامة لمفضلة العميل، الأحدث أولًا */
    public static function ids(OnlineStore $store, Party $party): array
    {
        return StoreFavorite::where('online_store_id', $store->id)->where('party_id', $party->id)
            ->join('products', 'products.id', '=', 'store_favorites.product_id')
            ->orderByDesc('store_favorites.id')->pluck('products.public_id')->all();
    }

    /** يضيف الصنف أو يزيله، ويرجع القائمة بعد التغيير */
    public static function toggle(OnlineStore $store, Party $party, string $publicId, bool $on): array
    {
        $product = self::head($store, $publicId);
        if ($product) {
            $on ? self::add($store, $party, [$product->id]) : StoreFavorite::where('online_store_id', $store->id)->where('party_id', $party->id)->where('product_id', $product->id)->delete();
        }

        return self::ids($store, $party);
    }

    /** يدمج مفضلة الجهاز في الحساب (لا يحذف شيئًا) */
    public static function merge(OnlineStore $store, Party $party, array $publicIds): array
    {
        $ids = collect(array_slice(array_unique(array_filter($publicIds, 'is_string')), 0, self::MAX))
            ->map(fn ($pid) => self::head($store, $pid)?->id)->filter()->unique()->all();
        self::add($store, $party, $ids);

        return self::ids($store, $party);
    }

    /**
     * يرصد التوفر لصفحة المفضلة: [معرّف عام => true] للأصناف التي عادت متوفرة بعد أن رآها العميل نافدة (تظهر مرة واحدة).
     * $out = [معرّف عام => نافد الآن؟]
     */
    public static function restocked(OnlineStore $store, Party $party, array $out): array
    {
        $rows = StoreFavorite::where('online_store_id', $store->id)->where('party_id', $party->id)
            ->join('products', 'products.id', '=', 'store_favorites.product_id')
            ->whereIn('products.public_id', array_keys($out))->get(['store_favorites.id', 'store_favorites.out_seen_at', 'products.public_id']);
        $back = [];
        foreach ($rows as $row) {
            $isOut = $out[$row->public_id];
            if ($isOut && ! $row->out_seen_at) {
                StoreFavorite::whereKey($row->id)->update(['out_seen_at' => now()]);
            } elseif (! $isOut && $row->out_seen_at) {
                $back[$row->public_id] = true;
                StoreFavorite::whereKey($row->id)->update(['out_seen_at' => null]);
            }
        }

        return $back;
    }

    /** الصنف الرئيسي في منشأة المتجر: المتغير يُحفظ بقالبه */
    private static function head(OnlineStore $store, string $publicId): ?Product
    {
        $p = Product::withTemplates()->where('establishment_id', $store->establishment_id)->where('public_id', $publicId)->first(['id', 'parent_id']);
        if ($p?->parent_id) {
            $p = Product::withTemplates()->where('establishment_id', $store->establishment_id)->find($p->parent_id, ['id', 'parent_id']);
        }

        return $p;
    }

    private static function add(OnlineStore $store, Party $party, array $productIds): void
    {
        $have = StoreFavorite::where('online_store_id', $store->id)->where('party_id', $party->id)->pluck('product_id')->all();
        $room = self::MAX - count($have);
        foreach (array_slice(array_values(array_diff($productIds, $have)), 0, max(0, $room)) as $id) {
            StoreFavorite::create(['online_store_id' => $store->id, 'party_id' => $party->id, 'product_id' => $id]);
        }
    }
}
