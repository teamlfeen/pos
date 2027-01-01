<?php

namespace App\Jobs;

use App\Models\Product;
use App\Support\ProductImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * صور الصنف من روابط ملف الاستيراد (TAS-3771): تُنزَّل في الخلفية (https فقط، و6 ميجابايت للصورة)،
 * وتُحفظ WebP كالمرفوعة: الأولى صورة الصنف إن لم تكن له صورة، والباقي في المعرض حتى حده. الرابط المعطوب يُتجاهل.
 */
class ImportProductImages implements ShouldQueue
{
    use Queueable;

    public const MAX_BYTES = 6 * 1024 * 1024;

    public int $tries = 2;

    public int $backoff = 120;

    public function __construct(public int $productId, public array $urls) {}

    public function handle(): void
    {
        $product = Product::find($this->productId);
        if (! $product) {
            return;
        }
        foreach (array_slice($this->urls, 0, 1 + ProductImage::MAX_GALLERY) as $url) {
            $gallery = (array) ($product->gallery ?? []);
            if ($product->image_path && count($gallery) >= ProductImage::MAX_GALLERY) {
                break;
            }
            if (! $bytes = self::fetch($url)) {
                continue;
            }
            $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
            Storage::disk('local')->put($path, $bytes);
            $product->forceFill($product->image_path ? ['gallery' => [...$gallery, $path]] : ['image_path' => $path])->save();
        }
    }

    /** بايتات WebP للصورة، أو null إن لم يكن الرابط صورة صالحة */
    public static function fetch(string $url): ?string
    {
        // https فقط، ولا عناوين داخلية (الرابط من ملف يرفعه التاجر)
        $host = parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || ! $host || ! filter_var(gethostbyname($host), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        try {
            $res = Http::timeout(15)->connectTimeout(5)->withUserAgent('LfeenPOS/1.0')
                ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $res->successful() && strlen($res->body()) <= self::MAX_BYTES ? ProductImage::encodeBytes($res->body()) : null;
    }
}
