<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\ProductLibrary as Library;
use App\Models\ProductLibraryItem;
use App\Support\AddonFit;
use App\Support\ProductImage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * مكتبات المنتجات الجاهزة (TAS-2978): يفعّل التاجر مكتبة نشاطه فتظهر أصنافها في البحث بعد أصنافه
 * (نقطة البيع، وصفحة الأصناف، وأمر الشراء، والمساعد)، ولا يُنسخ منها شيء حتى يختار صنفًا أو يمسح باركوده:
 * عندها يُنشأ الصنف في حسابه بسعره المقترح (adopt) ويعدّله كأي صنف.
 */
class ProductLibrary
{
    /** مفتاح المكتبة المختارة للمنشأة: واحدة فقط (TAS-3697)، والمنشآت القديمة التي فعّلت أكثر تُعامل بأولاها */
    public function enabledIds(Establishment $est): array
    {
        return array_slice(array_values(array_map('intval', (array) data_get($est->settings, 'product_libraries', []))), 0, 1);
    }

    /**
     * المكتبات المتاحة للمنشأة: مكتبات أنشطتها الفعّالة فقط، والمختارة سابقًا لتُوقف إن شاء (BUG-5145). النشاط الموقوف لا يُقترح له شيء،
     * والنشاط الذي ليس له مكتبة (كإكسسوارات السيارات) لا يرى مكتبات الأنشطة الأخرى.
     */
    public function available(Establishment $est): Collection
    {
        $kinds = AddonFit::kindsOf($est);
        $on = $this->enabledIds($est);

        return Library::query()->where('is_active', true)->withCount('items')->orderBy('id')->get()
            ->each(function (Library $l) use ($kinds, $on) {
                $l->suggested = (bool) array_intersect((array) $l->kinds, $kinds);
                $l->enabled = in_array($l->id, $on, true);
            })
            ->filter(fn (Library $l) => $l->suggested || $l->enabled)
            ->sortByDesc(fn (Library $l) => [$l->enabled, $l->suggested])->values();
    }

    /**
     * للمنشأة مكتبة تخص نشاطها أو مكتبة اختارتها، فيظهر رابط «مكتبة المنتجات» (BUG-5145). أنواع المكتبات محفوظة عشر دقائق،
     * والأنشطة الفعّالة مقروءة مرة للطلب، فلا تضيف القائمة استعلامًا.
     */
    public function offered(?Establishment $est): bool
    {
        if (! $est) {
            return false;
        }
        if ($this->enabledIds($est)) {
            return true;
        }
        $kinds = AddonFit::kindsOf($est);
        $libraries = Cache::remember('product-libraries-kinds', 600, fn () => Library::query()->where('is_active', true)->has('items')->get(['kinds'])
            ->map(fn (Library $l) => (array) $l->kinds)->all());

        return $kinds && collect($libraries)->contains(fn ($k) => (bool) array_intersect($k, $kinds));
    }

    /** المكتبات المقترحة لنشاط المنشأة وغير المفعّلة بعد */
    public function suggestions(Establishment $est): Collection
    {
        return $this->available($est)->filter(fn ($l) => $l->suggested && ! $l->enabled && $l->items_count > 0)->values();
    }

    /**
     * المتجر الجديد يبدأ بمكتبة نشاطه مفعّلة (TAS-3103)، فيجد البحث منتجاتها من أول يوم. لا يُنسخ منها شيء حتى يختار صنفًا،
     * ويغيّرها أو يوقفها من صفحة الأصناف متى شاء. المنشأة التي اختارت مكتبتها (ولو أوقفتها) لا تُمس.
     * مكتبة واحدة فقط (TAS-3697): مكتبة النشاط الخاصة أولًا، ومكتبة البحث بالباركود تعمل بالمسح دون تفعيل.
     * product_libraries_auto: التفعيل من النظام لا من التاجر، فلا تُعدّ به خطوة «أول المنتجات» في الإعداد (Onboarding).
     */
    public function enableSuggested(Establishment $est): void
    {
        if (data_get($est->settings, 'product_libraries') !== null) {
            return;
        }
        $settings = (array) $est->settings;
        $pick = $this->available($est)->filter(fn (Library $l) => $l->suggested)->sortBy(fn (Library $l) => $l->barcode_lookup ? 1 : 0)->first();
        $settings['product_libraries'] = $pick ? [$pick->id] : [];
        $settings['product_libraries_auto'] = true;
        $est->forceFill(['settings' => $settings])->save();
    }

    /** التاجر يختار مكتبة واحدة (TAS-3697): اختيار مكتبة يحل محل السابقة، والإيقاف يتركه بلا مكتبة */
    public function enable(Establishment $est, Library $library, bool $on = true): void
    {
        abort_unless($library->is_active, 404);
        $ids = $on ? collect([$library->id]) : collect($this->enabledIds($est))->reject(fn ($id) => $id === $library->id);
        $settings = (array) $est->settings;
        $settings['product_libraries'] = $ids->values()->all();
        unset($settings['product_libraries_auto']);
        $est->forceFill(['settings' => $settings])->save();
    }

    /**
     * البحث في المكتبات المفعّلة: كل كلمة في نص البحث المطبّع (الاسمان والعلامة والتصنيف)، أو الباركود كاملًا.
     * الباركود يُبحث عنه أيضًا في مكتبات barcode_lookup (المنتجات الاستهلاكية في السعودية) ولو لم يفعّلها التاجر.
     * لا يعيد ما عند التاجر أصلًا (بالباركود أو بالاسم نفسه)، ولا يكرر الباركود ولا الاسم (المسعّر أولًا).
     * البحث بالاسم يعرض المطابق لقاعدة التسمية فقط (is_valid، TAS-3103).
     */
    public function search(Establishment $est, string $q, int $limit = 8): Collection
    {
        $ids = $this->enabledIds($est);
        $q = trim(preg_replace('/\s+/u', ' ', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])));
        $barcode = (bool) preg_match('/^\d{6,}$/', $q);
        if ((! $ids && ! $barcode) || mb_strlen($q) < 2) {
            return collect();
        }
        $libraries = Library::query()->where('is_active', true)->where(fn ($x) => $barcode ? $x->whereIn('id', $ids)->orWhere('barcode_lookup', true) : $x->whereIn('id', $ids))->pluck('id');
        if ($libraries->isEmpty()) {
            return collect();
        }
        $query = ProductLibraryItem::query()->whereIn('product_library_id', $libraries);
        if ($barcode) {
            $query->whereIn('barcode', array_unique([$q, ltrim($q, '0'), str_pad($q, 13, '0', STR_PAD_LEFT)]));
        } else {
            // بالاسم: المطابق لقاعدة التسمية فقط (TAS-3103)، والمخالف يبقى للبحث بالباركود حتى يُصحَّح
            $query->where('is_valid', true);
            foreach (array_slice(explode(' ', ProductLibraryItem::fold($q)), 0, 5) as $w) {
                $query->where('search', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w).'%');
            }
        }
        $items = $query->orderByDesc('adopted')->orderByDesc('price')->orderBy('name')->limit($limit * 3)->get();
        if ($items->isEmpty()) {
            return $items;
        }
        $codes = $items->pluck('barcode')->filter()->all();
        $taken = $codes ? DB::table('product_barcodes')->where('establishment_id', $est->id)->whereIn('barcode', $codes)->pluck('barcode')->all() : [];
        $names = Product::query()->where('establishment_id', $est->id)->whereIn('name', $items->pluck('name'))->pluck('name')->all();

        return $items->reject(fn ($i) => in_array($i->barcode, $taken, true) || in_array($i->name, $names, true))
            ->unique(fn ($i) => $i->barcode ?: 'id'.$i->id)->unique(fn ($i) => ProductLibraryItem::fold($i->name))->take($limit)->values();
    }

    /** يمكن للمنشأة إضافة الصنف: مكتبته مفعّلة لها، أو مكتبة بحث بالباركود والصنف له باركود */
    public function reachable(Establishment $est, ProductLibraryItem $item): bool
    {
        $library = $item->library;

        return $library && $library->is_active && (in_array($library->id, $this->enabledIds($est), true) || ($library->barcode_lookup && $item->barcode));
    }

    /** الصنف بلا سعر مقترح (من مصدر لا أسعار فيه): يكتب التاجر سعره عند الإضافة */
    public function needsPrice(ProductLibraryItem $item): bool
    {
        return (float) $item->price <= 0;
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
            'brand' => $item->brandLabel(), 'needs_price' => $this->needsPrice($item),
        ];
    }

    /**
     * إنشاء الصنف في حساب التاجر من المكتبة: الاسمان والباركود والتصنيف (بالاسم، ويُنشأ إن لم يوجد) والحجم والصورة،
     * والسعر المقترح (بطريقة تسعير المنشأة: priceFor). الصنف الموجود بالباركود يُعاد كما هو.
     */
    public function adopt(Establishment $est, ProductLibraryItem $item, ?float $price = null): Product
    {
        abort_unless($this->reachable($est, $item), 404);
        if ($price === null && $this->needsPrice($item)) {
            throw ValidationException::withMessages(['price' => __('هذا الصنف بلا سعر مقترح. اكتب سعر البيع.')]);
        }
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
        if ($this->ensureImage($item)) {
            ProductImage::copyFrom($product, $item->image_path);
        }

        return $product->refresh();
    }

    /**
     * صورة الصنف محفوظة عندنا: صورة المصدر (image_url) تُنزَّل أول مرة وتُحفظ WebP في المكتبة، فيأخذها كل من يضيفه بعدها.
     * فشل التنزيل لا يوقف الإضافة.
     */
    public function ensureImage(ProductLibraryItem $item): bool
    {
        if ($item->image_path) {
            return true;
        }
        if (! $item->image_url || ! str_starts_with($item->image_url, 'https://')) {
            return false;
        }
        try {
            $res = Http::timeout(6)->connectTimeout(3)->withUserAgent('LfeenPOS/1.0')->withOptions(['allow_redirects' => ['max' => 2, 'protocols' => ['https']]])->get($item->image_url);
            $bytes = $res->successful() && strlen($res->body()) <= 6 * 1024 * 1024 ? ProductImage::encodeBytes($res->body()) : null;
        } catch (\Throwable) {
            return false;
        }
        if (! $bytes) {
            return false;
        }
        $path = 'library-images/'.$item->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, $bytes);
        $item->forceFill(['image_path' => $path])->saveQuietly();

        return true;
    }
}
