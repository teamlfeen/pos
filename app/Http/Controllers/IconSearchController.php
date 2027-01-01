<?php

namespace App\Http\Controllers;

use App\Support\CategoryIcons;
use App\Support\IconLibrary;
use App\Support\MenuArt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** البحث في مكتبة الأيقونات بالاسم العربي أو الإنجليزي (طلب حسن #47): لنافذة أيقونة الميزة في تصميم المنيو ونافذة التصنيف */
class IconSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:60'], 'for' => ['nullable', 'in:menu,category'], 'best' => ['nullable', 'boolean']]);
        $own = ($data['for'] ?? 'menu') === 'category' ? CategoryIcons::all() : MenuArt::ICONS;
        $hits = match (true) {
            IconLibrary::has($data['q']) => [$data['q']], // أيقونة محفوظة تُعرض عند فتح التعديل
            $request->boolean('best') => array_filter([IconLibrary::suggest($data['q'], $own)]),
            default => array_column(IconLibrary::search($data['q'], $own), 'key'),
        };

        return response()->json(['icons' => array_values(array_map(fn ($k) => [
            'key' => $k,
            'name' => isset($own[$k]) ? __($own[$k][0]) : IconLibrary::name($k),
            'svg' => (string) MenuArt::icon($k, 'size-6') ?: (string) CategoryIcons::svg($k, 'size-6'),
        ], $hits))]);
    }
}
