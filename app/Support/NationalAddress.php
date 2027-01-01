<?php

namespace App\Support;

/**
 * العنوان الوطني للعميل أو المورد (parties.address) بترتيب سبل: العنوان المختصر أولًا، ثم المنطقة والمدينة والحي والشارع
 * ورقم المبنى والرقم الإضافي والرمز البريدي، والإحداثيات من الخريطة (lat/lng).
 */
class NationalAddress
{
    public const KEYS = ['short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'lat', 'lng'];

    /** مناطق المملكة الثلاث عشرة (التسمية الرسمية) */
    public const REGIONS = ['الرياض', 'مكة المكرمة', 'المدينة المنورة', 'القصيم', 'المنطقة الشرقية', 'عسير', 'تبوك', 'حائل', 'الحدود الشمالية', 'جازان', 'نجران', 'الباحة', 'الجوف'];

    /** قواعد التحقق بالبادئة address.* */
    public static function rules(): array
    {
        return [
            'address.short_address' => ['nullable', 'regex:/^[A-Za-z]{4}\d{4}$/'],
            'address.region' => ['nullable', 'in:'.implode(',', self::REGIONS)],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.district' => ['nullable', 'string', 'max:100'],
            'address.street' => ['nullable', 'string', 'max:150'],
            'address.building' => ['nullable', 'digits:4'],
            'address.additional_number' => ['nullable', 'digits:4'],
            'address.postal_code' => ['nullable', 'digits:5'],
            'address.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'address.lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public static function messages(): array
    {
        return ['address.short_address.regex' => __('العنوان المختصر 4 حروف إنجليزية ثم 4 أرقام، مثل RRRD2929.')];
    }

    /** يرتّب المفاتيح ويحذف الفارغ (null إن لم يبق شيء)، والعنوان المختصر بأحرف كبيرة */
    public static function clean(?array $a): ?array
    {
        $a = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => is_string($a[$k] ?? null) ? trim($a[$k]) : ($a[$k] ?? null)])->filter(fn ($v) => filled($v))->all();
        if (isset($a['short_address'])) {
            $a['short_address'] = strtoupper($a['short_address']);
        }

        return $a ?: null;
    }

    /** سطر الطباعة: «المبنى الشارع، الحي، المدينة الرمز-الإضافي، المنطقة، العنوان المختصر» */
    public static function line(?array $a): string
    {
        $a = (array) $a;
        $zip = trim(($a['postal_code'] ?? '').(filled($a['additional_number'] ?? null) ? '-'.$a['additional_number'] : ''), '-');

        return collect([
            trim(($a['building'] ?? '').' '.($a['street'] ?? '')), $a['district'] ?? null, trim(($a['city'] ?? '').' '.$zip),
            filled($a['region'] ?? null) ? (str_starts_with($a['region'], 'المنطقة') ? $a['region'] : __('منطقة :r', ['r' => $a['region']])) : null, $a['short_address'] ?? null,
        ])->filter(fn ($v) => filled($v))->implode('، ');
    }
}
