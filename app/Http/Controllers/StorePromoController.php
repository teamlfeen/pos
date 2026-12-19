<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\StoreBanner;
use App\Services\StoreBanners;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** البنرات الإعلانية في واجهة المتجر (TAS-2838): الصورة وعدّاد النقر والظهور */
class StorePromoController extends Controller
{
    public function image(string $slug, string $file): BinaryFileResponse
    {
        $store = $this->store($slug);
        $banner = StoreBanner::where('online_store_id', $store->id)
            ->where(fn ($q) => $q->where('image', 'like', '%/'.$file)->orWhere('image_mobile', 'like', '%/'.$file))->first();
        $path = $banner ? collect([$banner->image, $banner->image_mobile])->first(fn ($p) => $p && basename($p) === $file) : null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** النقر يُحسب ثم يحوّل إلى الوجهة (الموقوف أو المنتهي يحوّل بلا عدّ) */
    public function click(string $slug, string $banner): RedirectResponse
    {
        $store = $this->store($slug);
        $row = StoreBanner::where(['online_store_id' => $store->id, 'public_id' => $banner])->firstOrFail();
        if ($row->state() === 'active') {
            StoreBanners::clicked($row);
        }

        return redirect()->away(StoreBanners::target($store, $row));
    }

    public function seen(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['ids' => ['required', 'array', 'max:20'], 'ids.*' => ['string', 'size:20']]);

        return response()->json(['ok' => true, 'n' => StoreBanners::seen($store, $data['ids'])]);
    }

    private function store(string $slug): OnlineStore
    {
        return OnlineStore::where('slug', $slug)->firstOrFail();
    }
}
