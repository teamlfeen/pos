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
            'enabled' => (bool) ($s['enabled'] ?? false),
            'prefix' => preg_match('/^\d{1,2}$/', (string) ($s['prefix'] ?? '')) ? (string) $s['prefix'] : '2',
            'plu_digits' => min(6, max(4, (int) ($s['plu_digits'] ?? 5))),
            'mode' => isset(self::MODES[$s['mode'] ?? '']) ? $s['mode'] : 'weight',
        ];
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
