<?php

namespace App\Shipping;

use App\Models\PlatformSetting;
use Illuminate\Http\Client\ConnectionException;

/**
 * الأسعار الأساسية لشركات الشحن في لوحة المنصة (طلب حسن 21/12): سعر كل شركة الفعلي في حساب المنصة لدى المزودين،
 * لشحنة مرجعية مدفوعة مسبقًا (الوزن الأساسي 1 كجم، وكيلو زائد من فرق سعر 2 كجم) بين مدينتين يختارهما المشرف.
 * الأرخص بين المزودين لكل شركة، ويُحفظ في PlatformSetting «shipping_rates» حتى التحديث التالي، وعليه تضع المنصة سعرها.
 */
final class BaseRates
{
    public const KEY = 'shipping_rates';

    public static function get(): array
    {
        return PlatformSetting::get(self::KEY);
    }

    /** الشركة في قائمتنا لاسم المزود، أو null */
    public static function codeFor(string $name): ?string
    {
        foreach (array_keys(Carriers::MATCH) as $code) {
            if (Carriers::matches($code, $name)) {
                return $code;
            }
        }

        return null;
    }

    /** شعار كل شركة من قائمة حساب المنصة لدى طرود، ثم من آخر تحديث للأسعار، ثم الشعار المحلي: [code => url] */
    public static function logos(): array
    {
        $logos = [];
        foreach (array_keys(Carriers::MATCH) as $code) {
            ($own = Carriers::localLogo($code, true)) && $logos[$code] = $own;
        }
        foreach (PlatformTorod::settings()['partners'] ?? [] as $p) {
            if (($p['logo'] ?? null) && ($code = self::codeFor($p['name'].' '.($p['name_ar'] ?? '')))) {
                $logos[$code] ??= $p['logo'];
            }
        }
        foreach (self::get()['rows'] ?? [] as $code => $r) {
            if ($r['logo'] ?? null) {
                $logos[$code] ??= $r['logo'];
            }
        }
        foreach (array_keys(Carriers::MATCH) as $code) {
            ($local = Carriers::localLogo($code)) && $logos[$code] ??= $local;
        }

        return $logos;
    }

    /**
     * طريقة الاستلام لكل شركة من قائمة طرود لحساب المنصة (pickup_status): true = يأتي المندوب إلى عنوان الاستلام (الفرع)،
     * false = يسلّم التاجر الشحنة في فرع الشركة أو نقطتها. الشركة الغائبة عن القائمة لا تظهر لها حالة.
     */
    public static function pickups(): array
    {
        $out = [];
        foreach (PlatformTorod::settings()['partners'] ?? [] as $p) {
            if (array_key_exists('pickup', $p) && ($code = self::codeFor($p['name'].' '.($p['name_ar'] ?? '')))) {
                $out[$code] = ($out[$code] ?? false) || (bool) $p['pickup'];
            }
        }

        return $out;
    }

    /** شركات في حساب المنصة ليست في قائمتنا بعد (تظهر للمشرف ليطلب إضافتها) */
    public static function unknownPartners(): array
    {
        return collect(PlatformTorod::settings()['partners'] ?? [])
            ->reject(fn ($p) => self::codeFor($p['name'].' '.($p['name_ar'] ?? '')))
            ->map(fn ($p) => ($p['name_ar'] ?? '') ?: $p['name'])->values()->all();
    }

    /** مدة التوصيل من المزود («3 Days» أو «2-3 days») بلغة الواجهة، وغير المفهوم يبقى كما هو */
    public static function eta(?string $eta): ?string
    {
        if (! preg_match('/^\s*(\d+)(?:\s*-\s*(\d+))?\s*days?\s*$/i', (string) $eta, $m)) {
            return $eta ?: null;
        }

        return isset($m[2]) ? __(':from–:to أيام', ['from' => $m[1], 'to' => $m[2]]) : trans_choice('{1} يوم واحد|{2} يومان|[3,10] :count أيام|[11,*] :count يومًا', (int) $m[1]);
    }

    /** مدة التوصيل للعرض: بلغة الواجهة، والمدى («2–7») معزول من اليسار لليمين فلا ينقلب داخل النص العربي */
    public static function etaHtml(?string $eta): ?\Illuminate\Support\HtmlString
    {
        $eta = self::eta($eta);

        return $eta === null ? null : new \Illuminate\Support\HtmlString(preg_replace('/(\d+)\s*[–-]\s*(\d+)/u', '<bdi dir="ltr">$1–$2</bdi>', e($eta)));
    }

    /**
     * يجلب الأسعار من كل مزود مفعّل ويحفظها.
     *
     * @return array{rows: array<string, array{cost:float, per_kg:float, eta:?string, logo:?string, provider:string}>, errors: array<string, string>}
     */
    public static function refresh(string $from, string $to): array
    {
        $rows = $errors = [];
        foreach (Carriers::providers() as $name => $cls) {
            try {
                if ($name === 'torod') {
                    $wh = PlatformTorod::referenceWarehouse($from);
                    $p = PlatformTorod::platform();
                    [$one, $two] = [$p->ratesFrom($wh, $to, 1, 100, false), $p->ratesFrom($wh, $to, 2, 100, false)];
                } else {
                    $p = $cls::platform();
                    [$one, $two] = [$p->ratesBetween($from, $to, 1, 100, false), $p->ratesBetween($from, $to, 2, 100, false)];
                }
            } catch (ShippingException|ConnectionException $e) {
                $errors[$name] = $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بالمزود — حاول بعد قليل.');

                continue;
            }
            $two = collect($two)->keyBy('id');
            foreach ($one as $r) {
                $code = self::codeFor(($r['key'] ?? '').' '.$r['name']);
                if (! $code) {
                    continue;
                }
                $cost = round($r['rate'] + $r['cod_fee'], 2);
                $next = $two[$r['id']] ?? null;
                if (! isset($rows[$code]) || $cost < $rows[$code]['cost']) {
                    $rows[$code] = ['cost' => $cost, 'per_kg' => $next ? max(0, round($next['rate'] - $r['rate'], 2)) : 0.0,
                        'eta' => $r['eta'] ?? null, 'logo' => $r['logo'] ?? null, 'provider' => $name];
                }
            }
        }
        if ($rows || ! $errors) {
            PlatformSetting::put(self::KEY, ['from' => $from, 'to' => $to, 'checked_at' => now()->toIso8601String(), 'rows' => $rows]);
        }

        return ['rows' => $rows, 'errors' => $errors];
    }
}
