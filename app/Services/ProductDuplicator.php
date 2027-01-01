<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تكرار المنتج (TAS-3752، مثل «تكرار المنتج» في سلة): نسخة كاملة بالأسعار والوحدات والإضافات والتصنيفات والقنوات
 * والصور والمتغيرات، باسم «(نسخة)» ورقم صنف جديد، وبلا باركود (فريد) ولا مخزون ولا حركات ولا تقييمات.
 * الصنف الجديد موقوف حتى يراجعه التاجر، فلا يظهر للعملاء بنسخة لم تُكمل بعد.
 */
class ProductDuplicator
{
    /** الجداول المرتبطة بالصنف التي تُنسخ صفوفها (الوحدة تُحوَّل إلى وحدة النسخة) */
    private const TABLES = ['product_branch_prices', 'price_list_items', 'product_modifier_group', 'category_product', 'product_relations', 'product_components'];

    /** أعمدة لا تُنسخ: الهوية والعدادات والتقييم وحالة التوفر */
    private const RESET = ['public_id', 'scale_code', 'rating_avg', 'rating_count', 'views', 'unavailable_at', 'back_at', 'deleted_at', 'created_at', 'updated_at'];

    public function duplicate(Product $source): Product
    {
        return DB::transaction(function () use ($source) {
            $copy = $this->copy($source, null, __(':name (نسخة)', ['name' => $source->name]));
            if ($source->has_variants) {
                Product::withTemplates()->where('parent_id', $source->id)->orderBy('variant_sort')->orderBy('id')->get()
                    ->each(fn (Product $v) => $this->copy($v, $copy, $v->name === $source->name ? $copy->name : str_replace($source->name, $copy->name, $v->name)));
            }

            return $copy;
        });
    }

    private function copy(Product $src, ?Product $parent, string $name): Product
    {
        $attrs = collect($src->getAttributes())->except(['id', ...self::RESET])->all();
        $attrs['name'] = mb_substr($name, 0, 255);
        if (filled($src->name_en)) {
            $attrs['name_en'] = mb_substr($src->name_en.' (Copy)', 0, 255);
        }
        $attrs['sku'] = Product::nextSku($src->establishment_id);
        $attrs['parent_id'] = $parent?->id ?? $attrs['parent_id'] ?? null;
        $attrs['is_active'] = $parent ? $src->is_active : false;
        foreach (['image_path', 'video_path', 'video_poster', 'gallery', 'option_images'] as $f) {
            unset($attrs[$f]);
        }

        Product::$logNote = __('نسخة من «:name» (#:sku)', ['name' => $src->name, 'sku' => $src->sku]);
        try {
            // القيم الخام كما في القاعدة (أعمدة JSON نصًا فلا تُرمَّز مرتين)
            $copy = new Product;
            $copy->setRawAttributes($attrs);
            $copy->save();
        } finally {
            Product::$logNote = null;
        }

        // الملفات باسم يبدأ برقم الصنف، فتُنسخ بأسماء جديدة حتى لا يحذف حذفُ صورة من أحدهما صورةَ الآخر
        $file = fn (?string $path) => $this->copyFile($path, $src->id, $copy->id);
        $options = $src->option_images;
        if (is_array($options) && isset($options['values'])) {
            $options['values'] = collect($options['values'])->map(fn ($paths) => array_values(array_filter(array_map($file, (array) $paths))))->all();
        }
        $prep = $src->prep;
        if (isset($prep['pack'])) {
            $prep['pack'] = $file($prep['pack']);
        }
        $copy->forceFill([
            'prep' => $prep ? array_filter($prep, fn ($v) => $v !== null) : null,
            'image_path' => $file($src->image_path),
            'video_path' => $file($src->video_path),
            'video_poster' => $file($src->video_poster),
            'gallery' => array_values(array_filter(array_map($file, (array) ($src->gallery ?? [])))) ?: null,
            'option_images' => $options,
        ])->saveQuietly();

        // الوحدات بلا باركود (فريد)، ثم الجداول المرتبطة بوحدات النسخة
        $unitMap = [];
        foreach (DB::table('product_units')->where('product_id', $src->id)->orderBy('id')->get() as $u) {
            $row = (array) $u;
            $old = $row['id'];
            unset($row['id']);
            $unitMap[$old] = DB::table('product_units')->insertGetId(['product_id' => $copy->id, 'barcode' => null] + $this->stamp('product_units', $row));
        }
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'product_id')) {
                continue;
            }
            foreach (DB::table($table)->where('product_id', $src->id)->get() as $r) {
                $row = (array) $r;
                unset($row['id']);
                if (array_key_exists('product_unit_id', $row) && $row['product_unit_id'] !== null) {
                    if (! isset($unitMap[$row['product_unit_id']])) {
                        continue;
                    }
                    $row['product_unit_id'] = $unitMap[$row['product_unit_id']];
                }
                DB::table($table)->insert(['product_id' => $copy->id] + $this->stamp($table, $row));
            }
        }

        return $copy;
    }

    /** وقت الإنشاء والتعديل للنسخة الآن */
    private function stamp(string $table, array $row): array
    {
        foreach (['created_at', 'updated_at'] as $c) {
            if (array_key_exists($c, $row)) {
                $row[$c] = now();
            }
        }

        return $row;
    }

    private function copyFile(?string $path, int $fromId, int $toId): ?string
    {
        $disk = Storage::disk('local');
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $base = basename($path);
        if (! preg_match('/^'.$fromId.'-([a-z0-9]+)\.(\w+)$/', $base, $m)) {
            return null;
        }
        $dst = dirname($path).'/'.$toId.'-'.Str::lower(Str::random(strlen($m[1]))).'.'.$m[2];
        $disk->copy($path, $dst);

        return $dst;
    }
}
