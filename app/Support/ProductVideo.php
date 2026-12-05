<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * فيديو الصنف (TAS-2970): فيديو واحد لكل صنف، دقيقة على الأكثر، بصورة غلاف اختيارية.
 * الثاني يُرفض إلا بطلب الاستبدال، والاستبدال والحذف يمسحان الملف القديم وغلافه.
 */
class ProductVideo
{
    public static function store(Product $product, UploadedFile $file, ?UploadedFile $poster = null, bool $replace = false): void
    {
        if ($product->video_path && ! $replace) {
            throw ValidationException::withMessages(['video' => __('للصنف فيديو واحد فقط. احذف الحالي أو استبدله.')]);
        }
        $seconds = VideoProbe::seconds($file->getRealPath());
        if ($seconds === null) {
            throw ValidationException::withMessages(['video' => __('تعذّرت قراءة مدة الفيديو. ارفع ملف MP4 أو WebM أو MOV سليمًا.')]);
        }
        if ($seconds > Product::VIDEO_SECONDS + 0.5) {
            throw ValidationException::withMessages(['video' => __('مدة الفيديو :s ثانية، والحد دقيقة واحدة.', ['s' => (int) ceil($seconds)])]);
        }

        $base = 'product-videos/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(16));
        $path = $base.'.'.($file->getMimeType() === 'video/webm' ? 'webm' : 'mp4');
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        $posterPath = null;
        if ($poster) {
            $posterPath = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
            Storage::disk('local')->put($posterPath, ProductImage::encode($poster, ProductImage::MAX));
        }

        self::deleteFiles($product);
        $product->forceFill(['video_path' => $path, 'video_poster' => $posterPath, 'video_seconds' => (int) ceil($seconds)])->save();
    }

    public static function remove(Product $product): void
    {
        self::deleteFiles($product);
        $product->forceFill(['video_path' => null, 'video_poster' => null, 'video_seconds' => null])->save();
    }

    private static function deleteFiles(Product $product): void
    {
        $disk = Storage::disk('local');
        if ($product->video_path) {
            $disk->delete($product->video_path);
        }
        if ($product->video_poster) {
            $disk->delete([$product->video_poster, dirname($product->video_poster).'/thumbs/'.basename($product->video_poster)]);
        }
    }
}
