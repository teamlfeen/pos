<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\QueryException;

/** إعداد على مستوى المنصة (key → JSON)، مخزّن مؤقتًا حتى يُحفظ من جديد */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function get(string $key, array $default = []): array
    {
        try {
            $value = Cache::rememberForever('platform-setting:'.$key, fn () => static::where('key', $key)->first()?->value ?? []);
        } catch (QueryException) {
            return $default; // قبل الترحيل لا يوجد الجدول، ولا يُخزَّن شيء مؤقتًا
        }

        return $value ?: $default;
    }

    public static function put(string $key, ?array $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('platform-setting:'.$key);
    }
}
