<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** صورة الصنف: تتصغّر لـ 800 بكسل وتتحفظ WebP (خفيفة لنقطة البيع والمتجر والتطبيق) */
class ProductImage
{
    public const MAX = 800;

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

    private static function webp(\GdImage $src, int $max): string
    {
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, $max / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $dst = imagecreatetruecolor($nw, $nh);
        // خلفية بيضاء للصور الشفافة (تطلع نظيفة في الوضع الفاتح والداكن)
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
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
