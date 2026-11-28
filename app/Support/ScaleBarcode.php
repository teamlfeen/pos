<?php

namespace App\Support;

use App\Models\Establishment;

/**
 * باركود الميزان (EAN-13 يبدأ بالبادئة): البادئة + رقم الصنف في الميزان (PLU) + القيمة + رقم التحقق.
 * القيمة = الوزن بالجرام (mode=weight) أو السعر بالهللة (mode=price). نفس الحساب في نقطة البيع (pos.blade).
 */
class ScaleBarcode
{
    public const MODES = ['weight' => 'الوزن (جرام)', 'price' => 'السعر (هللة)'];

    /** @return array{enabled:bool, prefix:string, plu_digits:int, mode:string} */
    public static function settings(Establishment $est): array
    {
        $s = $est->settings['scale'] ?? [];

        return [
            // تعمل فقط والإضافة «الميزان وباركود الوزن» مفعّلة
            'enabled' => (bool) ($s['enabled'] ?? false) && Addons::on($est, 'scale'),
            'prefix' => preg_match('/^\d{1,2}$/', (string) ($s['prefix'] ?? '')) ? (string) $s['prefix'] : '2',
            'plu_digits' => min(6, max(4, (int) ($s['plu_digits'] ?? 5))),
            'mode' => isset(self::MODES[$s['mode'] ?? '']) ? $s['mode'] : 'weight',
        ];
    }

    /**
     * باركود عبوة موزونة (ملصق الميزان): value = الوزن بالكجم أو السعر بالريال حسب mode. null لو القيمة ما تتسع في الخانات.
     */
    public static function build(array $s, string $plu, float $value): ?string
    {
        $len = strlen($s['prefix']);
        $digits = 12 - $len - $s['plu_digits'];
        $raw = (int) round($value * ($s['mode'] === 'weight' ? 1000 : 100));
        if (! preg_match('/^\d+$/', $plu) || strlen(ltrim($plu, '0')) > $s['plu_digits'] || $raw <= 0 || $raw >= 10 ** $digits) {
            return null;
        }
        $body = $s['prefix'].str_pad(ltrim($plu, '0') ?: '0', $s['plu_digits'], '0', STR_PAD_LEFT).str_pad((string) $raw, $digits, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($body) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return $body.((10 - $sum % 10) % 10);
    }

    /** @return array{plu:string, value:float}|null value = كجم أو ريال */
    public static function parse(string $code, array $s): ?array
    {
        $len = strlen($s['prefix']);
        if (! $s['enabled'] || ! preg_match('/^\d{13}$/', $code) || ! str_starts_with($code, $s['prefix'])) {
            return null;
        }
        $plu = substr($code, $len, $s['plu_digits']);
        $raw = (int) substr($code, $len + $s['plu_digits'], 12 - $len - $s['plu_digits']);

        return ['plu' => ltrim($plu, '0') ?: '0', 'value' => $s['mode'] === 'weight' ? $raw / 1000 : $raw / 100];
    }
}
