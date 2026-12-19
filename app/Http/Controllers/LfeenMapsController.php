<?php

namespace App\Http\Controllers;

use App\Services\LfeenMaps;
use App\Support\Brand;
use App\Support\GoogleMaps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * خرائط لفين (TAS-3206): جذر maps.lfeen.com (‎/places‎) خريطة بملء الشاشة لكل فروع المنشآت التي نشرت صفحة فروعها،
 * وبياناتها JSON (‎/places.json‎) تُحمَّل بعد فتح الصفحة، وخريطة الموقع لمحركات البحث.
 */
class LfeenMapsController extends Controller
{
    public function index(): View
    {
        $data = LfeenMaps::data();

        return view('lfeen-maps.index', [
            'url' => $this->root(), 'mapsKey' => GoogleMaps::key(),
            'brands' => $data['brands'], 'count' => count($data['places']),
            'sectors' => $data['sectors'], 'cities' => $data['cities'],
        ]);
    }

    /** ‎?l=ar|en‎ في الرابط نفسه، فلا يخلط التخزين المؤقت في المتصفح بين اللغتين */
    public function places(Request $request): JsonResponse
    {
        return response()->json(LfeenMaps::data((string) $request->query('l', 'ar')), 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'public, max-age=300');
    }

    /** خريطة الموقع: الجذر، وصفحة فروع كل منشأة، وصفحة كل فرع */
    public function sitemap(): Response
    {
        $data = LfeenMaps::data('ar');
        $urls = [$this->root(), ...array_column($data['brands'], 'url'), ...array_column($data['places'], 'url')];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn ($u) => '<url><loc>'.e($u).'</loc></url>', $urls)).'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function root(): string
    {
        return ($r = Brand::root('maps')) ? $r.'/' : route('lfeen-maps.index');
    }
}
