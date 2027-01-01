<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Product;
use App\Support\Addons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * وضع السائح (إضافة tourist): فاتورة السائح تُصدر بلا ضريبة القيمة المضافة على السلع التي يخرج بها من المملكة،
 * وتبقى الضريبة على ما يُستهلك داخلها: الخدمات دائمًا، والتصنيفات والأصناف التي يستثنيها المالك (الأغذية، المطاعم…).
 * السعر قبل الضريبة لا يتغير: في الأسعار الشاملة يدفع السائح السعر مطروحًا منه الضريبة.
 * الإعدادات: establishments.settings.tourist = {min_total, nationality_required}.
 */
class TouristSales
{
    /** رمز الإعفاء في الفاتورة الإلكترونية: تصدير سلع خارج المملكة (يحملها السائح معه) */
    public const EXEMPTION_CODE = 'VATEX-SA-32';

    public const EXEMPTION_REASON = 'بيع لسائح: سلع تُصدَّر خارج المملكة مع المسافر';

    public static function on(?Establishment $est): bool
    {
        return (bool) $est?->vat_number && Addons::on($est, 'tourist');
    }

    /** @return array{min_total: float, nationality_required: bool} */
    public static function settings(Establishment $est): array
    {
        $s = (array) ($est->settings['tourist'] ?? []);

        return ['min_total' => (float) ($s['min_total'] ?? 0), 'nationality_required' => (bool) ($s['nationality_required'] ?? true)];
    }

    /**
     * أرقام الأصناف التي تبقى عليها الضريبة للسائح: الخدمات، والمستثنى بنفسه أو بصنفه الأب أو بتصنيفه.
     *
     * @return array<int, true>
     */
    public static function excludedIds(int $establishmentId): array
    {
        return DB::table('products as p')
            ->leftJoin('products as parent', 'parent.id', '=', 'p.parent_id')
            ->leftJoin('categories as c', 'c.id', '=', DB::raw('COALESCE(p.category_id, parent.category_id)'))
            ->where('p.establishment_id', $establishmentId)
            ->where(fn ($q) => $q->where('p.type', 'service')->orWhere('p.tourist_excluded', true)
                ->orWhere('parent.tourist_excluded', true)->orWhere('c.tourist_excluded', true))
            ->pluck('p.id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    public static function excluded(Product $product): bool
    {
        return isset(self::excludedIds((int) $product->establishment_id)[$product->id]);
    }

    /** بيانات السائح من الطلب بعد التحقق، أو null إن لم تكن فاتورة سائح */
    public static function buyer(Establishment $est, ?array $data): ?array
    {
        if (! $data || ! array_filter($data)) {
            return null;
        }
        if (! self::on($est)) {
            throw ValidationException::withMessages(['tourist' => $est->vat_number
                ? __('وضع السائح غير مفعّل — فعّله من الإعدادات ← الإضافات.')
                : __('وضع السائح للمنشأة المسجلة في ضريبة القيمة المضافة فقط.')]);
        }
        $t = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $errors = [];
        if (blank($t['name'] ?? null)) {
            $errors['tourist.name'] = __('اكتب اسم السائح كما في جوازه.');
        }
        if (blank($t['passport'] ?? null)) {
            $errors['tourist.passport'] = __('اكتب رقم جواز السائح.');
        }
        if (self::settings($est)['nationality_required'] && blank($t['nationality'] ?? null)) {
            $errors['tourist.nationality'] = __('اختر جنسية السائح.');
        }
        if (! blank($t['nationality'] ?? null) && ! isset(self::COUNTRIES[strtoupper((string) $t['nationality'])])) {
            $errors['tourist.nationality'] = strtoupper((string) $t['nationality']) === 'SA' ? __('المواطن السعودي لا يُعد سائحًا.') : __('الجنسية غير صحيحة.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return array_filter([
            'name' => mb_substr($t['name'], 0, 120),
            'passport' => mb_strtoupper(mb_substr($t['passport'], 0, 30)),
            'nationality' => blank($t['nationality'] ?? null) ? null : strtoupper((string) $t['nationality']),
        ]);
    }

    /** الحد الأدنى لمشتريات السائح المعفاة (بعد الخصم وقبل الضريبة) */
    public static function assertMinimum(Establishment $est, array $lines): void
    {
        $min = self::settings($est)['min_total'];
        $free = array_sum(array_map(fn ($l) => $l['tourist_free'] ? $l['net'] : 0, $lines));
        if ($free <= 0) {
            throw ValidationException::withMessages(['tourist' => __('لا يوجد في الفاتورة صنف معفى للسائح — كل أصنافها مستثناة، فأصدرها فاتورة عادية.')]);
        }
        if ($min > 0 && $free + 0.004 < $min) {
            throw ValidationException::withMessages(['tourist' => __('الحد الأدنى لمشتريات السائح المعفاة :min قبل الضريبة، والمعفى في هذه الفاتورة :free.', ['min' => number_format($min, 2), 'free' => number_format($free, 2)])]);
        }
    }

    /** الجنسيات المتاحة: رمز ISO => [العربي، الإنجليزي] (بلا السعودية؛ «أخرى» يقبل أي رمز من حرفين) */
    public const COUNTRIES = [
        'AE' => ['الإمارات', 'UAE'],
        'BH' => ['البحرين', 'Bahrain'],
        'KW' => ['الكويت', 'Kuwait'],
        'OM' => ['عُمان', 'Oman'],
        'QA' => ['قطر', 'Qatar'],
        'YE' => ['اليمن', 'Yemen'],
        'IQ' => ['العراق', 'Iraq'],
        'JO' => ['الأردن', 'Jordan'],
        'SY' => ['سوريا', 'Syria'],
        'LB' => ['لبنان', 'Lebanon'],
        'PS' => ['فلسطين', 'Palestine'],
        'EG' => ['مصر', 'Egypt'],
        'SD' => ['السودان', 'Sudan'],
        'LY' => ['ليبيا', 'Libya'],
        'TN' => ['تونس', 'Tunisia'],
        'DZ' => ['الجزائر', 'Algeria'],
        'MA' => ['المغرب', 'Morocco'],
        'MR' => ['موريتانيا', 'Mauritania'],
        'SO' => ['الصومال', 'Somalia'],
        'DJ' => ['جيبوتي', 'Djibouti'],
        'KM' => ['جزر القمر', 'Comoros'],
        'TR' => ['تركيا', 'Turkey'],
        'IR' => ['إيران', 'Iran'],
        'PK' => ['باكستان', 'Pakistan'],
        'IN' => ['الهند', 'India'],
        'BD' => ['بنغلاديش', 'Bangladesh'],
        'LK' => ['سريلانكا', 'Sri Lanka'],
        'NP' => ['نيبال', 'Nepal'],
        'AF' => ['أفغانستان', 'Afghanistan'],
        'ID' => ['إندونيسيا', 'Indonesia'],
        'MY' => ['ماليزيا', 'Malaysia'],
        'SG' => ['سنغافورة', 'Singapore'],
        'PH' => ['الفلبين', 'Philippines'],
        'TH' => ['تايلاند', 'Thailand'],
        'VN' => ['فيتنام', 'Vietnam'],
        'CN' => ['الصين', 'China'],
        'JP' => ['اليابان', 'Japan'],
        'KR' => ['كوريا الجنوبية', 'South Korea'],
        'KZ' => ['كازاخستان', 'Kazakhstan'],
        'UZ' => ['أوزبكستان', 'Uzbekistan'],
        'AZ' => ['أذربيجان', 'Azerbaijan'],
        'RU' => ['روسيا', 'Russia'],
        'UA' => ['أوكرانيا', 'Ukraine'],
        'GB' => ['المملكة المتحدة', 'United Kingdom'],
        'IE' => ['أيرلندا', 'Ireland'],
        'FR' => ['فرنسا', 'France'],
        'DE' => ['ألمانيا', 'Germany'],
        'IT' => ['إيطاليا', 'Italy'],
        'ES' => ['إسبانيا', 'Spain'],
        'PT' => ['البرتغال', 'Portugal'],
        'NL' => ['هولندا', 'Netherlands'],
        'BE' => ['بلجيكا', 'Belgium'],
        'CH' => ['سويسرا', 'Switzerland'],
        'AT' => ['النمسا', 'Austria'],
        'SE' => ['السويد', 'Sweden'],
        'NO' => ['النرويج', 'Norway'],
        'DK' => ['الدنمارك', 'Denmark'],
        'FI' => ['فنلندا', 'Finland'],
        'PL' => ['بولندا', 'Poland'],
        'CZ' => ['التشيك', 'Czechia'],
        'GR' => ['اليونان', 'Greece'],
        'RO' => ['رومانيا', 'Romania'],
        'HU' => ['المجر', 'Hungary'],
        'BA' => ['البوسنة والهرسك', 'Bosnia and Herzegovina'],
        'AL' => ['ألبانيا', 'Albania'],
        'US' => ['الولايات المتحدة', 'United States'],
        'CA' => ['كندا', 'Canada'],
        'MX' => ['المكسيك', 'Mexico'],
        'BR' => ['البرازيل', 'Brazil'],
        'AR' => ['الأرجنتين', 'Argentina'],
        'AU' => ['أستراليا', 'Australia'],
        'NZ' => ['نيوزيلندا', 'New Zealand'],
        'ZA' => ['جنوب أفريقيا', 'South Africa'],
        'NG' => ['نيجيريا', 'Nigeria'],
        'GH' => ['غانا', 'Ghana'],
        'SN' => ['السنغال', 'Senegal'],
        'ET' => ['إثيوبيا', 'Ethiopia'],
        'ER' => ['إريتريا', 'Eritrea'],
        'KE' => ['كينيا', 'Kenya'],
        'TZ' => ['تنزانيا', 'Tanzania'],
        'UG' => ['أوغندا', 'Uganda'],
        'ML' => ['مالي', 'Mali'],
        'NE' => ['النيجر', 'Niger'],
        'TD' => ['تشاد', 'Chad'],
    ];

    /** @return array<string, string> رمز => الاسم بلغة العرض، مرتبة أبجديًا */
    public static function countries(): array
    {
        $i = app()->getLocale() === 'ar' ? 0 : 1;
        $out = array_map(fn ($n) => $n[$i], self::COUNTRIES);
        asort($out);

        return $out;
    }

    public static function countryName(?string $code): ?string
    {
        return $code ? (self::COUNTRIES[$code][app()->getLocale() === 'ar' ? 0 : 1] ?? $code) : null;
    }
}
