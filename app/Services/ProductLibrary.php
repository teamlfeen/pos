<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\ProductLibrary as Library;
use App\Models\ProductLibraryItem;
use App\Support\ProductImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مكتبات المنتجات الجاهزة (TAS-2978): يفعّل التاجر مكتبة نشاطه فتظهر أصنافها في البحث بعد أصنافه
 * (نقطة البيع، وصفحة الأصناف، وأمر الشراء، والمساعد)، ولا يُنسخ منها شيء حتى يختار صنفًا أو يمسح باركوده:
 * عندها يُنشأ الصنف في حسابه بسعره المقترح (adopt) ويعدّله كأي صنف.
 */
class ProductLibrary
{
    /** مفاتيح المكتبات المفعّلة للمنشأة */
    public function enabledIds(Establishment $est): array
    {
        return array_values(array_map('intval', (array) data_get($est->settings, 'product_libraries', [])));
    }

    /** المكتبات المتاحة للمنشأة: المقترحة لنشاطها أولًا */
    public function available(Establishment $est): Collection
    {
        $kinds = array_filter([$est->business_kind, ...DB::table('activities')->where('establishment_id', $est->id)->pluck('kind')->all()]);
        $on = $this->enabledIds($est);

        return Library::query()->where('is_active', true)->withCount('items')->orderBy('id')->get()
            ->each(function (Library $l) use ($kinds, $on) {
                $l->suggested = (bool) array_intersect((array) $l->kinds, $kinds);
                $l->enabled = in_array($l->id, $on, true);
            })
            ->sortByDesc(fn (Library $l) => [$l->enabled, $l->suggested])->values();
    }

    /** المكتبات المقترحة لنشاط المنشأة وغير المفعّلة بعد */
    public function suggestions(Establishment $est): Collection
    {
        return $this->available($est)->filter(fn ($l) => $l->suggested && ! $l->enabled && $l->items_count > 0)->values();
    }

    public function enable(Establishment $est, Library $library, bool $on = true): void
    {
        abort_unless($library->is_active, 404);
        $ids = collect($this->enabledIds($est))->reject(fn ($id) => $id === $library->id);
        if ($on) {
            $ids->push($library->id);
        }
        $settings = (array) $est->settings;
        $settings['product_libraries'] = $ids->values()->all();
        $est->forceFill(['settings' => $settings])->save();
    }

    /**
     * البحث في المكتبات المفعّلة: كل كلمة في الاسم (عربي أو إنجليزي) أو التصنيف، أو الباركود كاملًا.
     * لا يعيد ما عند التاجر أصلًا (بالباركود أو بالاسم نفسه).
     */
    public function search(Establishment $est, string $q, int $limit = 8): Collection
    {
        $ids = $this->enabledIds($est);
        $q = trim(preg_replace('/\s+/u', ' ', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])));
        if (! $ids || mb_strlen($q) < 2) {
            return collect();
        }
        $query = ProductLibraryItem::query()->whereIn('product_library_id', Library::query()->whereIn('id', $ids)->where('is_active', true)->select('id'));
        if (preg_match('/^\d{6,}$/', $q)) {
            $query->where('barcode', $q);
        } else {
            foreach (array_slice(explode(' ', $q), 0, 5) as $w) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w).'%';
                $query->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('name_en', 'like', $like)->orWhere('category', 'like', $like));
            }
        }
        $items = $query->orderByDesc('adopted')->orderBy('name')->limit($limit * 3)->get();
        if ($items->isEmpty()) {
            return $items;
        }
        $codes = $items->pluck('barcode')->filter()->all();
        $taken = $codes ? DB::table('product_barcodes')->where('establishment_id', $est->id)->whereIn('barcode', $codes)->pluck('barcode')->all() : [];
        $names = Product::query()->where('establishment_id', $est->id)->whereIn('name', $items->pluck('name'))->pluck('name')->all();

        return $items->reject(fn ($i) => in_array($i->barcode, $taken, true) || in_array($i->name, $names, true))->take($limit)->values();
    }

    /**
     * السعر المقترح بطريقة تسعير المنشأة: محفوظ في المكتبة شاملًا الضريبة (سعر الرف)،
     * فيُحوَّل إلى ما قبل الضريبة إن كانت أسعار المنشأة بلا ضريبة.
     */
    public function priceFor(Establishment $est, ProductLibraryItem $item): float
    {
        $rate = $est->vat_number && ! $est->prices_include_vat ? (float) (Tax::default($est)?->rate ?? 0) : 0;

        return round($item->price / (1 + $rate / 100), 2);
    }

    /** الصنف بشكل نتائج البحث (JSON) */
    public function row(ProductLibraryItem $item): array
    {
        return [
            'id' => $item->id, 'name' => $item->label(), 'barcode' => $item->barcode, 'category' => $item->categoryLabel(),
            'size' => $item->sizeLabel(), 'price' => $item->price, 'img' => $item->imageUrl(), 'unit' => Product::unitLabel($item->unit),
        ];
    }

    /**
     * إنشاء الصنف في حساب التاجر من المكتبة: الاسمان والباركود والتصنيف (بالاسم، ويُنشأ إن لم يوجد) والحجم والصورة،
     * والسعر المقترح (بطريقة تسعير المنشأة: priceFor). الصنف الموجود بالباركود يُعاد كما هو.
     */
    public function adopt(Establishment $est, ProductLibraryItem $item, ?float $price = null): Product
    {
        abort_unless(in_array($item->product_library_id, $this->enabledIds($est), true) && $item->library?->is_active, 404);
        if ($item->barcode) {
            $existing = Product::query()->where('establishment_id', $est->id)
                ->whereIn('id', DB::table('product_barcodes')->where('establishment_id', $est->id)->where('barcode', $item->barcode)->select('product_id'))->first();
            if ($existing) {
                return $existing;
            }
            if (Product::query()->where('establishment_id', $est->id)->where('sku', $item->barcode)->exists()) {
                throw ValidationException::withMessages(['barcode' => __('الباركود مستخدم رقمًا لصنف آخر: :codes', ['codes' => $item->barcode])]);
            }
        }
        // أُضيف من قبل (أو عنده صنف بالاسم نفسه): لا يتكرر
        if ($same = Product::query()->where('establishment_id', $est->id)->where('name', $item->name)->first()) {
            return $same;
        }

        $product = DB::transaction(function () use ($est, $item, $price) {
            $category = null;
            if ($item->category) {
                $category = Category::query()->firstOrCreate(['establishment_id' => $est->id, 'name' => $item->category], ['name_en' => $item->category_en]);
            }
            $product = Product::create([
                'establishment_id' => $est->id, 'sku' => Product::nextSku($est->id), 'name' => $item->name, 'name_en' => $item->name_en,
                'category_id' => $category?->id, 'type' => 'stock', 'unit' => isset(Product::UNIT_CODES[$item->unit]) ? $item->unit : 'pcs',
                'net_amount' => $item->net_amount, 'net_unit' => $item->net_unit, 'price' => $price ?? $this->priceFor($est, $item), 'cost' => 0,
                'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true,
            ]);
            if ($item->barcode) {
                $product->barcodes()->create(['establishment_id' => $est->id, 'barcode' => $item->barcode, 'quantity' => 1]);
            }
            ProductLibraryItem::query()->whereKey($item->id)->increment('adopted');

            return $product;
        });
        if ($item->image_path) {
            ProductImage::copyFrom($product, $item->image_path);
        }

        return $product->refresh();
    }
}
