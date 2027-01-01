<?php

namespace App\Http\Controllers;

use App\Support\Brand;
use App\Support\Locales;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;

/**
 * النظام كله تطبيقًا يُثبَّت من الآيباد والجوال (TAS-3446): ملف التطبيق يفتح اللوحة بلا شريط المتصفح.
 * على نطاق متجر خاص (TAS-2727) يحمل اسم علامة المتجر، وإلا «نظام لفين».
 */
class AppManifestController extends Controller
{
    public function manifest(): JsonResponse
    {
        $locale = app()->getLocale();
        // الاسم الكامل في نافذة التثبيت وقائمة التطبيقات، والقصير تحت الأيقونة على الشاشة الرئيسية
        $store = StoreDomain::current()?->brandLabel();
        $short = $store ?? Brand::name();
        $name = $store ?? __('نظام :brand', ['brand' => Brand::name()]);

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => $short,
            'description' => __('نقطة البيع والمخزون والمحاسبة والفوترة الإلكترونية في تطبيق واحد.'),
            'lang' => $locale,
            'dir' => Locales::dir($locale),
            'start_url' => route('dashboard', ['source' => 'app'], false),
            'scope' => '/',
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation' => 'any',
            'background_color' => '#0a0a0a',
            'theme_color' => '#0a0a0a',
            'categories' => ['business', 'finance', 'productivity'],
            'icons' => [
                ['src' => asset('brand/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('brand/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('brand/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('نقطة البيع'), 'url' => route('pos', [], false)],
                ['name' => __('الفواتير'), 'url' => route('invoices.index', [], false)],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
