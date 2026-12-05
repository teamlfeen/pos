<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * العنوان الوطني من سُبل (واجهة National Address): خرائط Google لا تعرف العنوان المختصر ولا الرقم الإضافي،
 * فتُقرأ من موقع الدبوس هنا على الخادم (المفتاح سري). المفتاح من لوحة المنصة ← الخرائط، مشفّرًا.
 */
class SplAddress
{
    public const URL = 'https://apina.address.gov.sa/NationalAddress/v3.1/Address/address-geocode';

    public static function key(): ?string
    {
        $enc = PlatformSetting::get('maps')['national_key'] ?? null;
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

    /**
     * العنوان الوطني لأقرب مبنى من الإحداثيات؛ null بلا مفتاح أو بلا نتيجة.
     *
     * @return array{short_address:?string, building:?string, additional_number:?string, postal_code:?string, street:?string, district:?string, city:?string, region:?string}|null
     */
    public static function lookup(float $lat, float $lng, string $lang = 'ar'): ?array
    {
        $key = self::key();
        if (! $key) {
            return null;
        }

        return Cache::remember('nat-addr:'.round($lat, 5).','.round($lng, 5).':'.$lang, 86400, function () use ($key, $lat, $lng, $lang) {
            try {
                // المفتاح في الترويسة api_key كما في توثيق البوابة الرسمية، وفي الاستعلام أيضًا للإصدارات القديمة
                $r = Http::timeout(8)->acceptJson()->withHeaders(['api_key' => $key])->get(self::URL, ['lat' => $lat, 'long' => $lng, 'language' => $lang === 'en' ? 'E' : 'A', 'format' => 'JSON', 'encode' => 'utf8', 'api_key' => $key])->json();
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
            $a = $r['Addresses'][0] ?? null;
            if (! is_array($a)) {
                return null;
            }
            $v = fn (string ...$keys) => collect($keys)->map(fn ($k) => trim((string) ($a[$k] ?? '')))->first(fn ($s) => $s !== '') ?: null;
            $short = strtoupper((string) $v('ShortAddress', 'ShortAddressCode', 'ShortCode'));

            return [
                'short_address' => preg_match('/^[A-Z]{4}\d{4}$/', $short) ? $short : null,
                'building' => $v('BuildingNumber'),
                'additional_number' => preg_match('/^\d{4}$/', (string) $v('AdditionalNumber')) ? $v('AdditionalNumber') : null,
                'postal_code' => preg_match('/^\d{5}$/', (string) $v('PostCode')) ? $v('PostCode') : null,
                'street' => $v('Street'),
                'district' => $v('District'),
                'city' => $v('City'),
                'region' => $v('RegionName'),
            ];
        });
    }
}
