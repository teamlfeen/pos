<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Party;
use Illuminate\Support\Facades\DB;

/**
 * عميل المنشأة بالرقم الضريبي فقط (مثل جرير): البحث في عملاء المنشأة أولًا، ثم في دليل المنصة
 * (المنشآت المسجلة عندنا، وملفات الشركات المكتملة عند المتاجر الأخرى: الاسم والسجل والعنوان الوطني،
 * وهي بيانات تُطبع أصلًا على كل فاتورة ضريبية)، فيُنشأ ملفها جاهزًا للفاتورة الضريبية (B2B) بلا إدخال يدوي.
 */
class CompanyDirectory
{
    /** رقم ضريبي سعودي: 15 رقمًا يبدأ وينتهي بـ 3 */
    public static function valid(?string $vat): bool
    {
        return (bool) preg_match('/^3\d{13}3$/', (string) $vat);
    }

    public static function local(int $establishmentId, string $vat): ?Party
    {
        return Party::query()->where('establishment_id', $establishmentId)->where('vat_number', $vat)->orderByDesc('is_customer')->orderBy('id')->first();
    }

    /** بيانات المنشأة من دليل المنصة: {name, cr_number, address} أو null */
    public static function find(string $vat, int $exceptEstablishmentId): ?array
    {
        $est = Establishment::query()->where('vat_number', $vat)->whereKeyNot($exceptEstablishmentId)->orderBy('id')->first();
        if ($est && self::complete((array) $est->address)) {
            return ['name' => $est->name, 'cr_number' => $est->cr_number, 'address' => self::address((array) $est->address)];
        }
        // أحدث ملف مكتمل عند متجر آخر (الشركة نفسها قد تُكتب بأسماء مختلفة؛ الأحدث أدق)
        $party = Party::query()->where('vat_number', $vat)->where('kind', 'company')->where('establishment_id', '!=', $exceptEstablishmentId)
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(20)->get()
            ->first(fn (Party $p) => self::complete((array) $p->address));

        return $party ? ['name' => $party->name, 'cr_number' => $party->cr_number, 'address' => self::address((array) $party->address)] : null;
    }

    /** ملف العميل الشركة في هذه المنشأة من بيانات الدليل */
    public static function import(int $establishmentId, string $vat, array $company): Party
    {
        return DB::transaction(fn () => Party::create([
            'establishment_id' => $establishmentId, 'kind' => 'company', 'name' => $company['name'], 'vat_number' => $vat,
            'cr_number' => $company['cr_number'] ?? null, 'address' => $company['address'] ?: null,
            'is_customer' => true, 'is_supplier' => false, 'balance' => 0,
        ]));
    }

    /** يكفي للفاتورة الضريبية: ما يشترطه Tax::buyerGaps من العنوان */
    private static function complete(array $a): bool
    {
        return ! array_filter(array_keys(Tax::BUYER_ADDRESS), fn ($k) => blank($a[$k] ?? null));
    }

    private static function address(array $a): array
    {
        return array_filter(array_intersect_key($a, array_flip(\App\Support\NationalAddress::KEYS)), fn ($v) => filled($v));
    }
}
