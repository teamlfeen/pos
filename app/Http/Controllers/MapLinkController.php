<?php

namespace App\Http\Controllers;

use App\Support\MapLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** رابط Google Maps ملصوق في بحث الخريطة (BUG-3296): الإحداثيات أو اسم المكان، والمختصر يُفتح في الخادم لأن المتصفح لا يتبع تحويله */
class MapLinkController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $url = trim((string) $request->validate(['u' => ['required', 'string', 'max:500']])['u']);
        if ($c = MapLink::resolve($url)) {
            return response()->json(['lat' => $c[0], 'lng' => $c[1]]);
        }
        $name = MapLink::allowed($url) ? MapLink::placeName($url) : null;

        return $name ? response()->json(['name' => $name])
            : response()->json(['message' => __('تعذر قراءة الموقع من هذا الرابط. انسخ رابط المكان من «مشاركة» في خرائط Google.')], 422);
    }
}
