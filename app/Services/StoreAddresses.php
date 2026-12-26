<?php

namespace App\Services;

use App\Models\CustomerAccountAddress;
use App\Models\Party;
use App\Models\PartyAddress;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * دفتر عناوين عميل المتجر (TAS-2772): عناوين التوصيل في party_addresses (kind=address) بحقول العنوان الوطني
 * والموقع على الخريطة. الطلب ينسخ العنوان المختار كما هو وقت الطلب (address وcity وlat/lng وaddress_meta).
 */
class StoreAddresses
{
    public const MAX = 20;

    /** قواعد نافذة العنوان: المدينة إجبارية، والحي إجباري ما لم يُحدَّد الموقع على الخريطة */
    public static function rules(string $prefix = ''): array
    {
        $rules = PartyAddressService::rules();
        unset($rules['phone'], $rules['contact_name']);
        $rules['label'] = ['required', 'string', 'max:40'];
        $rules['city'] = ['required', 'string', 'max:100'];
        $rules['district'] = ['nullable', 'required_without:'.$prefix.'lat', 'string', 'max:100'];
        $rules['details'] = ['nullable', 'string', 'max:255'];

        return collect($rules)->mapWithKeys(fn ($r, $k) => [$prefix.$k => $r])->all();
    }

    public static function attributes(string $prefix = ''): array
    {
        return collect([
            'label' => __('اسم العنوان'), 'short_address' => __('العنوان المختصر'), 'region' => __('المنطقة'), 'city' => __('المدينة'), 'district' => __('الحي'),
            'street' => __('الشارع'), 'building' => __('رقم المبنى'), 'additional_number' => __('الرقم الإضافي'), 'postal_code' => __('الرمز البريدي'), 'details' => __('وصف المبنى'),
        ])->mapWithKeys(fn ($v, $k) => [$prefix.$k => $v])->all();
    }

    public static function messages(string $prefix = ''): array
    {
        return [$prefix.'short_address.regex' => __('العنوان المختصر 4 أحرف متبوعة بـ 4 أرقام، مثل ABCD1234.'), $prefix.'district.required_without' => __('اكتب الحي أو حدّد الموقع على الخريطة.')];
    }

    /** دفتر العناوين: دفتر حساب المنصة للعميل المرتبط بحساب موحّد (TAS-2926)، وإلا عناوين سجله في المنشأة */
    public static function book(Party $customer): HasMany
    {
        return CustomerAccounts::accountOf($customer)?->addresses() ?? $customer->deliveryAddresses();
    }

    public static function list(Party $customer)
    {
        return self::book($customer)->get();
    }

    public static function find(Party $customer, ?string $id): PartyAddress
    {
        return self::book($customer)->where('public_id', (string) $id)->firstOrFail();
    }

    public static function save(Party $customer, array $data, ?PartyAddress $address = null): PartyAddress
    {
        if (! $address && self::book($customer)->count() >= self::MAX) {
            throw ValidationException::withMessages(['label' => __('الحد :max عنوانًا — احذف عنوانًا لا تستخدمه.', ['max' => self::MAX])]);
        }
        if ($account = CustomerAccounts::accountOf($customer)) {
            return CustomerAccounts::saveAddress($account, $data, $address instanceof CustomerAccountAddress ? $address : null);
        }

        return app(PartyAddressService::class)->save($customer, 'address', $data, $address);
    }

    public static function delete(PartyAddress $address): void
    {
        $address instanceof CustomerAccountAddress ? CustomerAccounts::deleteAddress($address) : app(PartyAddressService::class)->delete($address);
    }

    /**
     * عنوان التوصيل في بيانات الطلب: عنوان محفوظ (address_id) للعميل المسجّل، أو حقول نافذة العنوان (addr)
     * للضيف — والعميل المسجّل يُحفظ عنوانه الجديد في دفتره. بلا أي منهما يبقى نص العنوان القديم كما هو.
     */
    public static function apply(array $data, ?Party $customer): array
    {
        $byCarrier = filled($data['carrier_id'] ?? null);
        if (filled($data['address_id'] ?? null)) {
            if (! $customer) {
                throw ValidationException::withMessages(['address_id' => __('سجّل الدخول لاستخدام عناوينك المحفوظة.')]);
            }
            $address = self::book($customer)->where('public_id', (string) $data['address_id'])->first()
                ?? throw ValidationException::withMessages(['address_id' => __('العنوان غير موجود — اختر عنوانًا آخر.')]);
        } elseif (! empty($data['addr'])) {
            $address = $customer ? self::save($customer, $data['addr'])
                : new PartyAddress(['short_address' => filled($data['addr']['short_address'] ?? null) ? strtoupper($data['addr']['short_address']) : null] + collect($data['addr'])->only(PartyAddress::FIELDS)->all());
        } else {
            return $data;
        }
        $meta = collect($address->payload())->except(['id', 'is_default', 'line'])->filter(fn ($v) => $v !== null && $v !== '')->all();

        return array_merge($data, [
            'address' => mb_substr($address->line(! $byCarrier) ?: $address->label, 0, 500),
            'city' => $address->city,
            'lat' => $address->lat, 'lng' => $address->lng,
            'address_meta' => $meta,
        ]);
    }
}
