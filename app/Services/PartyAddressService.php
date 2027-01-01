<?php

namespace App\Services;

use App\Models\Party;
use App\Models\PartyAddress;
use Illuminate\Support\Facades\DB;

/** عناوين العميل وفروع المورد: عنوان افتراضي واحد لكل نوع، وأول عنوان يصير افتراضي تلقائيًا */
class PartyAddressService
{
    public static function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            'short_address' => ['nullable', 'regex:/^[A-Za-z]{4}\d{4}$/'],
            'region' => ['nullable', 'string', 'max:60'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'street' => ['nullable', 'string', 'max:150'],
            'building' => ['nullable', 'string', 'max:20'],
            'additional_number' => ['nullable', 'digits:4'],
            'postal_code' => ['nullable', 'digits:5'],
            'details' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ];
    }

    /** أسماء الحقول في رسائل التحقق («رقم المبنى» لا building ولا primary.building)، والبادئة لعنوان نافذة العميل (primary) */
    public static function attributes(string $prefix = ''): array
    {
        $names = ['label' => 'اسم العنوان', 'short_address' => 'العنوان المختصر', 'region' => 'المنطقة', 'city' => 'المدينة', 'district' => 'الحي', 'street' => 'الشارع',
            'building' => 'رقم المبنى', 'additional_number' => 'الرقم الإضافي', 'postal_code' => 'الرمز البريدي', 'details' => 'وصف المبنى', 'phone' => 'رقم الجوال', 'contact_name' => 'اسم المستلم'];

        return collect($names)->mapWithKeys(fn ($n, $k) => [($prefix ? "$prefix.$k" : $k) => __($n)])->all();
    }

    public const MESSAGES = ['phone.regex' => 'يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).', 'short_address.regex' => 'العنوان المختصر 4 أحرف متبوعة بـ 4 أرقام، مثل ABCD1234.'];

    public function save(Party $party, string $kind, array $data, ?PartyAddress $address = null): PartyAddress
    {
        return DB::transaction(function () use ($party, $kind, $data, $address) {
            $row = collect($data)->only(PartyAddress::FIELDS)->map(fn ($v) => $v === '' ? null : $v)->all();
            if (! empty($row['phone'])) {
                $row['phone'] = preg_replace('/^(\+?966)/', '0', $row['phone']);
            }
            if (! empty($row['short_address'])) {
                $row['short_address'] = strtoupper($row['short_address']);
            }
            foreach (['lat', 'lng'] as $k) {
                if (isset($row[$k])) {
                    $row[$k] = round((float) $row[$k], 7);
                }
            }
            $first = ! $party->addresses()->where('kind', $kind)->whereKeyNot($address?->id)->exists();
            $default = $first || ! empty($data['is_default']) || ($address?->is_default && ! array_key_exists('is_default', $data));
            $address ??= new PartyAddress(['party_id' => $party->id, 'kind' => $kind]);
            $address->fill($row + ['is_default' => $default])->save();
            if ($default) {
                PartyAddress::where('party_id', $party->id)->where('kind', $kind)->whereKeyNot($address->id)->update(['is_default' => false]);
            }

            return $address;
        });
    }

    /** العنوان/الفرع الرئيسي من نافذة الطرف: يحدّث الافتراضي أو ينشئه (الفارغ ما ينحفظ) */
    public function savePrimary(Party $party, string $kind, array $data): ?PartyAddress
    {
        // الحقول الموجودة في النافذة فقط (الفارغ منها يمسح القيمة)، والحقول اللي مو في النافذة تبقى كما هي
        $data = collect($data)->only(PartyAddress::FIELDS)->all();
        $filled = array_filter($data, fn ($v) => $v !== null && $v !== '');
        $current = $party->addresses()->where('kind', $kind)->where('is_default', true)->first();
        if (! array_diff_key($filled, ['label' => 1])) {
            return $current;
        }
        $data['label'] = ($data['label'] ?? null) ?: ($current?->label ?? ($kind === 'branch' ? 'الفرع الرئيسي' : 'العنوان الرئيسي'));

        return $this->save($party, $kind, $data + ['is_default' => true], $current);
    }

    public function delete(PartyAddress $address): void
    {
        DB::transaction(function () use ($address) {
            $address->delete();
            if ($address->is_default) {
                PartyAddress::where('party_id', $address->party_id)->where('kind', $address->kind)->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });
    }
}
