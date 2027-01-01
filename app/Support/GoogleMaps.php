<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * خرائط Google للمنصة (TAS-2777): مفتاح Maps JavaScript API يُدخل من لوحة المنصة ويُحفظ مشفّرًا.
 * المفتاح يصل إلى متصفح العميل بطبيعته، فيُقيَّد بنطاقات المنصة والمتاجر في Google Cloud.
 */
class GoogleMaps
{
    public static function key(): ?string
    {
        $enc = PlatformSetting::get('maps')['key'] ?? null;
        try {
            return $enc ? Crypt::decryptString($enc) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function enabled(): bool
    {
        return filled(self::key());
    }

    /** إحداثيات عنوان نصي عبر Geocoding API (يعمل حين لا يقيَّد المفتاح بالنطاق فقط)؛ null عند الفشل */
    public static function geocode(string $address): ?array
    {
        $key = self::key();
        if (! $key || trim($address) === '') {
            return null;
        }
        try {
            $r = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/geocode/json', ['address' => $address, 'region' => 'sa', 'language' => 'ar', 'key' => $key])->json();
        } catch (\Throwable) {
            return null;
        }
        $loc = ($r['status'] ?? '') === 'OK' ? ($r['results'][0]['geometry']['location'] ?? null) : null;

        return $loc ? [round((float) $loc['lat'], 7), round((float) $loc['lng'], 7)] : null;
    }
}
