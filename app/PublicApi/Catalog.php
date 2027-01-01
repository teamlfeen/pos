<?php

namespace App\PublicApi;

use App\Http\Controllers\ProductController;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\Product;
use App\Rules\ItemName;
use App\Services\VariantService;
use App\Support\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * المنتجات والتصنيفات في الواجهة البرمجية العامة (TAS-3371، المرحلة 1): الشكل المنشور والإنشاء والتعديل.
 * المعرّفات public_id، والمبالغ نصوص بخانتين مع عملة المنشأة، والتواريخ ISO 8601.
 */
class Catalog
{
    public function __construct(private Establishment $est) {}

    public static function money(mixed $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    public function product(Product $p): array
    {
        $p->loadMissing(['category:id,public_id', 'parent:id,public_id', 'barcodes', 'extraCategories:id,public_id']);

        return [
            'id' => $p->public_id, 'object' => 'product', 'sku' => $p->sku, 'name' => $p->name, 'name_en' => $p->name_en,
            'description' => $p->description, 'description_en' => $p->description_en, 'type' => $p->type, 'unit' => $p->unit,
            'price' => self::money($p->price), 'cost' => self::money($p->cost), 'currency' => Currency::code($this->est->currency),
            // الشحن (TAS-3774، TAS-3759): الوزن بالكيلوجرام، ورمز التنسيق الجمركي، وبلد المنشأ ISO2
            'weight' => $p->weight !== null ? (float) $p->weight : null, 'hs_code' => $p->hs_code, 'origin_country' => $p->origin_country,
            'category' => $p->category?->public_id,
            'categories' => array_values(array_filter([$p->category?->public_id, ...$p->extraCategories->pluck('public_id')->reject(fn ($c) => $c === $p->category?->public_id)->all()])), // TAS-3751
            'parent' => $p->parent?->public_id, 'has_variants' => (bool) $p->has_variants,
            'barcodes' => $p->barcodes->map(fn ($b) => ['barcode' => $b->barcode, 'quantity' => (float) $b->quantity])->values()->all(),
            'active' => (bool) $p->is_active, 'sellable' => (bool) $p->is_sellable, 'purchasable' => (bool) $p->is_purchasable,
            'image_url' => $p->imageUrl(), 'created_at' => $p->created_at?->toIso8601ZuluString(), 'updated_at' => $p->updated_at?->toIso8601ZuluString(),
        ];
    }

    public function category(Category $c): array
    {
        $c->loadMissing('parent:id,public_id');

        return ['id' => $c->public_id, 'object' => 'category', 'name' => $c->name, 'name_en' => $c->name_en, 'parent' => $c->parent?->public_id,
            'sort' => (int) $c->sort, 'icon' => $c->icon, 'image_url' => $c->imageUrl(),
            'created_at' => $c->created_at?->toIso8601ZuluString(), 'updated_at' => $c->updated_at?->toIso8601ZuluString()];
    }

    public function products()
    {
        return Product::withTemplates()->where('products.establishment_id', $this->est->id);
    }

    public function categories()
    {
        return Category::query()->where('categories.establishment_id', $this->est->id);
    }

    public function findProduct(string $id): Product
    {
        return $this->products()->where('public_id', $id)->first() ?? throw ApiError::notFound('product');
    }

    public function findCategory(string $id): Category
    {
        return $this->categories()->where('public_id', $id)->first() ?? throw ApiError::notFound('category');
    }

    private function categoryId(?string $id, string $param = 'category'): ?int
    {
        if (blank($id)) {
            return null;
        }

        return $this->categories()->where('public_id', $id)->value('id')
            ?? throw new ApiError(422, 'invalid_request_error', 'category_missing', __('التصنيف غير موجود.'), $param);
    }

    /** الإنشاء أو التعديل الجزئي: الحقول المرسلة فقط تتغير، وbarcodes تستبدل الباركودات كلها */
    public function saveProduct(array $in, ?Product $p = null): Product
    {
        $d = Validator::make($in, [
            'name' => [$p ? 'sometimes' : 'required', 'string', 'max:255', new ItemName], 'name_en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'], 'description_en' => ['nullable', 'string', 'max:5000'],
            'sku' => ['sometimes', 'nullable', 'alpha_dash', 'max:50', Rule::unique('products', 'sku')->where('establishment_id', $this->est->id)->ignore($p?->id)],
            'type' => [$p ? 'prohibited' : 'nullable', 'in:stock,service'], 'unit' => ['sometimes', 'string', 'max:20'],
            'price' => [$p ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:9999999'], 'cost' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'category' => ['sometimes', 'nullable', 'string', 'max:40'],
            'barcodes' => ['sometimes', 'array', 'max:20'], 'barcodes.*' => ['required'],
            'barcodes.*.barcode' => ['sometimes', 'string', 'max:64'], 'barcodes.*.quantity' => ['sometimes', 'numeric', 'min:1', 'max:100000'],
            'active' => ['sometimes', 'boolean'], 'sellable' => ['sometimes', 'boolean'], 'purchasable' => ['sometimes', 'boolean'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0.001', 'max:1000'],
            'hs_code' => ['sometimes', 'nullable', 'string', 'max:20', fn ($a, $v, $fail) => blank($v) || \App\Shipping\HsCodes::valid($v) ? null : $fail(__('رمز التنسيق الجمركي أرقام فقط، من 6 إلى 12 رقمًا.'))],
            'origin_country' => ['sometimes', 'nullable', 'string', 'size:2', fn ($a, $v, $fail) => blank($v) || \App\Support\WorldCountries::has($v) ? null : $fail(__('اختر بلد المنشأ من القائمة.'))],
        ], ['type.prohibited' => __('لا يتغير نوع الصنف بعد إنشائه.')])->validate();

        $attrs = collect($d)->only(['name', 'name_en', 'description', 'description_en', 'unit', 'price', 'cost'])->all();
        foreach (['weight' => fn ($v) => round((float) $v, 3), 'hs_code' => fn ($v) => \App\Shipping\HsCodes::normalize($v), 'origin_country' => fn ($v) => strtoupper($v)] as $k => $norm) {
            if (array_key_exists($k, $d)) {
                $attrs[$k] = filled($d[$k]) ? $norm($d[$k]) : null;
            }
        }
        foreach (['active' => 'is_active', 'sellable' => 'is_sellable', 'purchasable' => 'is_purchasable'] as $k => $col) {
            if (array_key_exists($k, $d)) {
                $attrs[$col] = (bool) $d[$k];
            }
        }
        if (array_key_exists('category', $d)) {
            $attrs['category_id'] = $this->categoryId($d['category']);
        }
        if (filled($d['sku'] ?? null)) {
            $attrs['sku'] = $d['sku'];
        }
        $barcodes = array_key_exists('barcodes', $d) ? collect($d['barcodes'])->map(fn ($b) => is_array($b)
            ? ['barcode' => preg_replace('/\s+/', '', (string) ($b['barcode'] ?? '')), 'quantity' => (float) ($b['quantity'] ?? 1)]
            : ['barcode' => preg_replace('/\s+/', '', (string) $b), 'quantity' => 1.0])->filter(fn ($b) => $b['barcode'] !== '')->unique('barcode')->values() : null;

        return DB::transaction(function () use ($p, $attrs, $barcodes) {
            if ($p) {
                $p->update($attrs);
                if ($p->has_variants) {
                    app(VariantService::class)->syncFromParent($p);
                }
            } else {
                $p = Product::create($attrs + ['establishment_id' => $this->est->id, 'type' => 'stock', 'unit' => 'pcs', 'cost' => 0,
                    'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true, 'sku' => $attrs['sku'] ?? Product::nextSku($this->est->id)]);
            }
            if ($barcodes !== null && ! $p->has_variants) {
                ProductController::assertBarcodesFree($p, $barcodes->pluck('barcode'));
                $p->barcodes()->delete();
                foreach ($barcodes as $row) {
                    $p->barcodes()->create($row + ['establishment_id' => $p->establishment_id]);
                }
            }

            return $p->fresh(['category:id,public_id', 'parent:id,public_id', 'barcodes']);
        });
    }

    public function saveCategory(array $in, ?Category $c = null): Category
    {
        $d = Validator::make($in, [
            'name' => [$c ? 'sometimes' : 'required', 'string', 'max:100', Rule::unique('categories', 'name')->where('establishment_id', $this->est->id)->ignore($c?->id)],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:100'], 'sort' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'parent' => ['sometimes', 'nullable', 'string', 'max:40'],
        ])->validate();
        $attrs = collect($d)->only(['name', 'name_en', 'sort'])->all();
        if (array_key_exists('parent', $d)) {
            $attrs['parent_id'] = $this->categoryId($d['parent'], 'parent');
        }

        return DB::transaction(function () use ($c, $attrs) {
            try {
                if ($c) {
                    $c->update($attrs);
                } else {
                    $c = Category::create($attrs + ['establishment_id' => $this->est->id, 'sort' => $attrs['sort'] ?? (int) $this->categories()->max('sort') + 1]);
                }
            } catch (\Illuminate\Validation\ValidationException $e) {
                // حلقة في الشجرة: الحقل في الواجهة اسمه parent
                throw \Illuminate\Validation\ValidationException::withMessages(['parent' => $e->errors()['parent_id'] ?? collect($e->errors())->flatten()->all()]);
            }

            return $c->fresh('parent:id,public_id');
        });
    }

    /** يُحذف التصنيف الفارغ فقط: بلا فروع ولا أصناف ولا قواعد أسعار */
    public function deleteCategory(Category $c): void
    {
        if (Category::where('parent_id', $c->id)->exists() || Product::withTemplates()->where('category_id', $c->id)->exists()
            || DB::table('price_list_items')->where('category_id', $c->id)->exists()) {
            throw new ApiError(409, 'invalid_request_error', 'category_in_use', __('لا يُحذف التصنيف لأن تحته تصنيفات فرعية أو أصناف أو قواعد أسعار. انقلها أولًا.'));
        }
        $c->delete();
    }
}
