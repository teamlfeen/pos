<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** صورة الصنف: تتصغّر لـ 800 بكسل وتتحفظ WebP (خفيفة لنقطة البيع والمتجر والتطبيق) */
class ProductImage
{
    public const MAX = 1600; // بدقة تكفي التكبير في معرض الصنف (TAS-3125)، والبطاقات بالمصغرة

    /** المصغرة لبطاقات القائمة والقوائم (تكفي شاشة الجوال بكثافة 2x) */
    public const THUMB = 400;

    public static function store(Product $product, UploadedFile $file): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            throw ValidationException::withMessages(['image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).')]);
        }
        $bytes = self::webp($src, self::MAX);
        imagedestroy($src);

        $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, $bytes);
        self::delete($product);
        $product->forceFill(['image_path' => $path])->save();

        return $path;
    }

    public const MAX_GALLERY = 8;

    /** صورة إضافية في معرض صفحة المنتج بالمتجر */
    public static function addToGallery(Product $product, UploadedFile $file): string
    {
        $gallery = (array) ($product->gallery ?? []);
        if (count($gallery) >= self::MAX_GALLERY) {
            throw ValidationException::withMessages(['image' => __('الحد :n صور إضافية للصنف.', ['n' => self::MAX_GALLERY])]);
        }
        $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, self::MAX));
        $product->forceFill(['gallery' => [...$gallery, $path]])->save();

        return $path;
    }

    /** ترتيب صور المعرض بأسماء ملفاتها (TAS-3125): الأسماء المجهولة تُتجاهل، والمنسية تبقى في آخره */
    public static function orderGallery(Product $product, array $files): void
    {
        $gallery = collect($product->gallery ?? []);
        $pos = array_flip(array_values($files));
        $product->forceFill(['gallery' => $gallery->sortBy(fn ($p, $i) => [$pos[basename($p)] ?? PHP_INT_MAX, $i])->values()->all() ?: null])->save();
    }

    public static function removeFromGallery(Product $product, string $file): void
    {
        $gallery = collect($product->gallery ?? []);
        $path = $gallery->first(fn ($p) => basename($p) === $file);
        if ($path) {
            Storage::disk('local')->delete([$path, dirname($path).'/thumbs/'.basename($path)]);
            $product->forceFill(['gallery' => $gallery->reject(fn ($p) => $p === $path)->values()->all() ?: null])->save();
        }
    }

    /**
     * صورة لقيمة خيار في قالب المتغيرات (TAS-2871)، مثل صور اللون الأحمر لكل مقاساته.
     * $transparent يحفظ الشفافية (صورة أُزيلت خلفيتها)، و$original أصل الصورة قبل إزالة الخلفية يُحفظ بجانبها للرجوع إليه.
     */
    public static function addOptionImage(Product $product, string $value, UploadedFile $file, bool $transparent = false, ?UploadedFile $original = null): string
    {
        $map = (array) ($product->option_images ?? []);
        $list = (array) ($map['values'][$value] ?? []);
        if (count($list) >= self::MAX_GALLERY) {
            throw ValidationException::withMessages(['image' => __('الحد :n صور لكل قيمة.', ['n' => self::MAX_GALLERY])]);
        }
        $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, self::MAX, $transparent));
        if ($original) {
            Storage::disk('local')->put(dirname($path).'/originals/'.basename($path), self::encode($original, 1600));
        }
        $map['values'][$value] = [...$list, $path];
        $product->forceFill(['option_images' => $map])->save();

        return $path;
    }

    public static function removeOptionImage(Product $product, string $file): void
    {
        $map = (array) ($product->option_images ?? []);
        foreach ((array) ($map['values'] ?? []) as $value => $paths) {
            $path = collect($paths)->first(fn ($p) => basename($p) === $file);
            if ($path) {
                $dir = dirname($path);
                Storage::disk('local')->delete([$path, $dir.'/thumbs/'.basename($path), $dir.'/originals/'.basename($path)]);
                $rest = array_values(array_filter($paths, fn ($p) => $p !== $path));
                if ($rest) {
                    $map['values'][$value] = $rest;
                } else {
                    unset($map['values'][$value]);
                }
                $product->forceFill(['option_images' => $map])->save();

                return;
            }
        }
    }

    /** يغيّر ترتيب صور قيمة (الأولى غلاف اللون) */
    public static function orderOptionImages(Product $product, string $value, array $files): void
    {
        $map = (array) ($product->option_images ?? []);
        $paths = collect($map['values'][$value] ?? []);
        $sorted = collect($files)->map(fn ($f) => $paths->first(fn ($p) => basename($p) === $f))->filter();
        $map['values'][$value] = $sorted->merge($paths->diff($sorted))->values()->all();
        $product->forceFill(['option_images' => $map])->save();
    }

    /** بنر رئيسية المتجر (عرض حتى 1600 بكسل) */
    public static function storeBanner(int $establishmentId, UploadedFile $file): string
    {
        $path = 'store-banners/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 1600));

        return $path;
    }

    /** صورة قسم في صفحات المتجر بالأقسام (TAS-2837): حتى 1600 بكسل */
    public static function storePageImage(int $establishmentId, UploadedFile $file, int $max = 1600): string
    {
        $path = 'store-pages/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, $max, self::isTransparent($file)));

        return $path;
    }

    /** صورة تسليم الهدية (TAS-2934): تظهر للمرسل في صفحة طلبه، حتى 1400 بكسل */
    public static function giftPhoto(int $establishmentId, UploadedFile $file): string
    {
        $path = 'gift-photos/'.$establishmentId.'/'.Str::lower(Str::random(20)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 1400));

        return $path;
    }

    /** صورة خيار من خيارات الإضافات (لون الباقة، التغليف…): مربعة صغيرة، 480 بكسل */
    public static function modifierOptionImage(int $establishmentId, UploadedFile $file): string
    {
        $path = 'modifier-options/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 480, self::isTransparent($file)));

        return $path;
    }

    /** صورة العميل مع تقييمه (TAS-2843): حتى 1200 بكسل */
    public static function reviewPhoto(int $establishmentId, UploadedFile $file): string
    {
        $path = 'store-reviews/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 1200));

        return $path;
    }

    /** صورة قسم في صف أقسام المتجر (TAS-2785): 480×480 للدائرة والمربع، و720×480 للمستطيل (TAS-3764)، و960×720 لبطاقات الاسم فوق الصورة (TAS-3771) */
    public static function storeCategoryImage(int $establishmentId, UploadedFile $file): string
    {
        $path = 'store-cats/'.$establishmentId.'/'.Str::lower(Str::random(16)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 960, self::isTransparent($file)));

        return $path;
    }

    /** صورة تصنيف الأصناف (TAS-2798): مربعة تقريبًا، 480 بكسل، والقديمة تُحذف */
    public static function storeCategory(Category $category, UploadedFile $file): string
    {
        $path = 'category-images/'.$category->establishment_id.'/'.$category->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 480, self::isTransparent($file)));
        self::deleteCategoryImage($category->image_path);
        $category->forceFill(['image_path' => $path])->saveQuietly();

        return $path;
    }

    public static function deleteCategoryImage(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** صورة فيها شفافية (PNG أو WebP أُزيلت خلفيتها في نافذة القص)؟ تُحفظ شفافة بدل خلفية بيضاء (TAS-2922) */
    /** عبوة البراند في قصة التحضير: صورة بشفافيتها (PNG أو WebP مقصوصة) في مجلد صور الصنف ليخدمها رابط صوره */
    public static function prepPack(Product $product, UploadedFile $file): string
    {
        $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, self::encode($file, 900, self::isTransparent($file)));

        return $path;
    }

    public static function isTransparent(UploadedFile $file): bool
    {
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $img) {
            return false;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, (int) floor(max($w, $h) / 60));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
                if ($c['alpha'] > 100) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function encode(UploadedFile $file, int $max, bool $transparent = false): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            throw ValidationException::withMessages(['image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).')]);
        }
        $bytes = self::webp($src, $max, $transparent);
        imagedestroy($src);

        return $bytes;
    }

    /** صورة من بايتات (صورة صنف المكتبة المرفوعة أو المنزّلة من رابط)، أو null إن لم تكن صورة */
    public static function encodeBytes(string $bytes, int $max = self::MAX): ?string
    {
        $src = $bytes !== '' ? @imagecreatefromstring($bytes) : false;
        if (! $src) {
            return null;
        }
        $out = self::webp($src, $max);
        imagedestroy($src);

        return $out;
    }

    /** نسخ صورة جاهزة (من مكتبة المنتجات) لتصبح صورة الصنف */
    public static function copyFrom(Product $product, string $path): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return;
        }
        $dst = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        $disk->copy($path, $dst);
        $product->forceFill(['image_path' => $dst])->save();
    }

    /** مسار المصغرة (تُولَّد من الأصلية عند أول طلب وتُحفظ بجانبها، وتُحذف معها) */
    public static function thumb(string $path): ?string
    {
        $disk = Storage::disk('local');
        $thumb = dirname($path).'/thumbs/'.basename($path);
        if (! $disk->exists($thumb)) {
            $src = $disk->exists($path) ? @imagecreatefromstring((string) $disk->get($path)) : false;
            if (! $src) {
                return null;
            }
            $disk->put($thumb, self::webp($src, self::THUMB));
            imagedestroy($src);
        }

        return $thumb;
    }

    private static function webp(\GdImage $src, int $max, bool $transparent = false): string
    {
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, $max / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $dst = imagecreatetruecolor($nw, $nh);
        if ($transparent) {
            // صورة أُزيلت خلفيتها وطلب التاجر إبقاءها شفافة
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        } else {
            // خلفية بيضاء للصور الشفافة (تطلع نظيفة في الوضع الفاتح والداكن)
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagewebp($dst, null, 82);
        imagedestroy($dst);

        return (string) ob_get_clean();
    }

    public static function delete(Product $product): void
    {
        if ($product->image_path) {
            Storage::disk('local')->delete([$product->image_path, dirname($product->image_path).'/thumbs/'.basename($product->image_path)]);
            $product->forceFill(['image_path' => null])->save();
        }
    }
}
