<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductRelation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * البدائل والمنتجات المشابهة والمكملة لكل الأنشطة (TAS-2980).
 * - التاجر يحدد: «بديل» و«مشابه» يظهران في الاتجاهين (إن كان ب بديلًا لأ فأ بديل لب)، و«مكمل» من الصنف إلى ما يُشترى معه فقط.
 * - النظام يضيف: «بديل جنيس» = دواء بالمادة الفعالة والتركيز نفسيهما (drug_key)، و«مقترح» = صنف من التصنيف نفسه بسعر قريب
 *   (حين لا يوجد بديل محدد ولا جنيس).
 * - الترتيب: المتوفر أولًا، ثم نوع العلاقة (بديل، جنيس، مشابه، مقترح)، ثم الأرخص.
 */
class Alternatives
{
    public const KINDS = ['alternative' => 'بديل', 'similar' => 'مشابه', 'complement' => 'مكمل'];

    /** تسمية كل نوع يظهر في القوائم، ومنها ما يقترحه النظام */
    public const LABELS = ['alternative' => 'بديل', 'generic' => 'بديل جنيس', 'similar' => 'مشابه', 'suggested' => 'مقترح', 'complement' => 'يُشترى معه'];

    public const ORDER = ['alternative' => 0, 'generic' => 1, 'similar' => 2, 'suggested' => 3, 'complement' => 4];

    public const MAX = 20;

    /** المادة الفعالة والتركيز بصيغة موحدة: أحرف صغيرة، والمواد المركبة مرتبة، والتركيز بلا مسافات (500 mg = 500mg) */
    public static function drugKey(?string $ingredient, ?string $strength): ?string
    {
        $ing = collect(preg_split('/\s*[+\/,،&]\s*|\s+و\s*/u', Str::lower(trim((string) $ingredient))))
            ->map(fn ($p) => preg_replace('/\s+/u', ' ', trim($p)))->filter()->sort()->values();
        if ($ing->isEmpty()) {
            return null;
        }
        $str = preg_replace('/\s+/u', '', Str::lower(str_replace(['٫', ','], '.', trim((string) $strength))));

        return Str::limit($ing->join('+').'|'.$str, 240, '');
    }

    /**
     * الأصناف المرتبطة بالصنف: [product_id => نوع العلاقة] بالترتيب، بلا الصنف نفسه.
     * $complements = إظهار المكملة أيضًا (صفحة المنتج في المتجر)، وبدونها بدائل فقط (نفاد الصنف في نقطة البيع).
     */
    public function relatedIds(Product $product, bool $complements = false): array
    {
        $ids = [];
        $rows = ProductRelation::where('establishment_id', $product->establishment_id)
            ->where(fn ($q) => $q->where('product_id', $product->id)->orWhere(fn ($q) => $q->where('related_id', $product->id)->whereIn('kind', ['alternative', 'similar'])))
            ->orderBy('sort')->orderBy('id')->get(['product_id', 'related_id', 'kind']);
        foreach ($rows as $r) {
            if ($r->kind === 'complement' && ! $complements) {
                continue;
            }
            $other = $r->product_id === $product->id ? $r->related_id : $r->product_id;
            $ids[$other] ??= $r->kind;
        }
        if ($product->drug_key) {
            Product::where('establishment_id', $product->establishment_id)->where('drug_key', $product->drug_key)->whereKeyNot($product->id)
                ->pluck('id')->each(function ($id) use (&$ids) { $ids[$id] ??= 'generic'; });
        }
        unset($ids[$product->id]);

        return $ids;
    }

    /**
     * البدائل جاهزة للعرض: [{product, kind, label, stock}] للأصناف المفعّلة القابلة للبيع.
     * $locationId = موقع التوفر (صندوق نقطة البيع)، وبدونه مجموع المواقع. والمقترح من التصنيف حين لا يوجد غيره.
     */
    public function for(Product $product, ?int $locationId = null, int $limit = 8, bool $complements = false, bool $suggest = true): Collection
    {
        $ids = $this->relatedIds($product, $complements);
        $hasAlt = collect($ids)->contains(fn ($k) => $k !== 'complement');
        if ($suggest && ! $hasAlt && $product->category_id) {
            $price = (float) $product->price;
            Product::where('establishment_id', $product->establishment_id)->where('category_id', $product->category_id)->whereKeyNot($product->id)
                ->where('is_active', true)->where('is_sellable', true)
                ->when($price > 0, fn ($q) => $q->whereBetween('price', [round($price * 0.5, 2), round($price * 1.5, 2)]))
                ->limit(30)->pluck('id')->each(function ($id) use (&$ids) { $ids[$id] ??= 'suggested'; });
        }
        if (! $ids) {
            return collect();
        }
        $products = Product::with('category:id,name')->whereIn('id', array_keys($ids))->where('establishment_id', $product->establishment_id)
            ->where('is_active', true)->where('is_sellable', true)->get();
        $stock = $this->stock($products->pluck('id')->all(), $locationId);

        return $products->map(fn (Product $p) => [
            'product' => $p, 'kind' => $ids[$p->id], 'label' => __(self::LABELS[$ids[$p->id]]),
            'stock' => $p->isStocked() ? (float) ($stock[$p->id] ?? 0) : null,
        ])->filter(fn ($r) => $r['kind'] !== 'suggested' || $r['stock'] === null || $r['stock'] > 0) // المقترح للمتوفر فقط
            ->sortBy([
                fn ($a, $b) => ($b['stock'] === null || $b['stock'] > 0) <=> ($a['stock'] === null || $a['stock'] > 0),
                fn ($a, $b) => self::ORDER[$a['kind']] <=> self::ORDER[$b['kind']],
                fn ($a, $b) => (float) $a['product']->price <=> (float) $b['product']->price,
            ])->take($limit)->values();
    }

    /** أرصدة الأصناف: في الموقع، أو مجموع كل المواقع */
    public function stock(array $ids, ?int $locationId = null): array
    {
        return DB::table('stock_levels')->whereIn('product_id', $ids)->when($locationId, fn ($q) => $q->where('location_id', $locationId))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as qty')->pluck('qty', 'product_id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * حفظ العلاقات من نافذة الصنف: [{related_id, kind}] — تُستبدل علاقات الصنف كلها.
     * يُهمل الصنف نفسه وأصناف المنشآت الأخرى والمكرر.
     */
    public function sync(Product $product, array $rows): void
    {
        $rows = collect($rows)->map(fn ($r) => ['related_id' => (int) ($r['related_id'] ?? 0), 'kind' => (string) ($r['kind'] ?? 'alternative')])
            ->filter(fn ($r) => $r['related_id'] && $r['related_id'] !== $product->id && isset(self::KINDS[$r['kind']]))
            ->unique(fn ($r) => $r['related_id'].'|'.$r['kind'])->take(self::MAX)->values();
        $valid = Product::where('establishment_id', $product->establishment_id)->whereIn('id', $rows->pluck('related_id'))->pluck('id')->flip();
        ProductRelation::where('product_id', $product->id)->delete();
        $rows->filter(fn ($r) => isset($valid[$r['related_id']]))->values()->each(fn ($r, $i) => ProductRelation::create([
            'establishment_id' => $product->establishment_id, 'product_id' => $product->id, 'related_id' => $r['related_id'], 'kind' => $r['kind'], 'sort' => $i,
        ]));
    }

    /**
     * علاقات المنشأة كلها لنقطة البيع: [product_id => [[id, kind]…]] في الاتجاهين، بلا المكمل.
     * البدائل الجنيسة تُحسب في الشاشة من drug_key.
     */
    public static function posMap(int $estId): array
    {
        $map = [];
        ProductRelation::where('establishment_id', $estId)->whereIn('kind', ['alternative', 'similar'])->orderBy('sort')->orderBy('id')
            ->get(['product_id', 'related_id', 'kind'])->each(function ($r) use (&$map) {
                $map[$r->product_id][] = [$r->related_id, $r->kind];
                $map[$r->related_id][] = [$r->product_id, $r->kind];
            });

        return $map;
    }

    /** البحث بالمادة الفعالة (الصيدلية): الأصناف التي تحتويها، مرتبة بالتوفر ثم السعر */
    public function byIngredient(int $estId, string $q, ?int $locationId = null, int $limit = 20): Collection
    {
        $q = Str::lower(trim($q));
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $products = Product::where('establishment_id', $estId)->where('is_active', true)->whereNotNull('drug_key')
            ->whereRaw('LOWER(drug_ingredient) LIKE ?', ['%'.addcslashes($q, '%_\\').'%'])->limit(100)->get();
        $stock = $this->stock($products->pluck('id')->all(), $locationId);

        return $products->map(fn (Product $p) => ['product' => $p, 'stock' => (float) ($stock[$p->id] ?? 0)])
            ->sortBy([fn ($a, $b) => ($b['stock'] > 0) <=> ($a['stock'] > 0), fn ($a, $b) => $a['product']->drug_key <=> $b['product']->drug_key, fn ($a, $b) => (float) $a['product']->price <=> (float) $b['product']->price])
            ->take($limit)->values();
    }
}
