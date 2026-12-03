<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\PriceChecker;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Addons;
use App\Support\ScaleBarcode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * معاينة الأسعار للعملاء (TAS-2902): جهاز في المعرض أو السوبرماركت يُربط بفرع برمز من 6 أرقام أو رابط QR،
 * ثم يعرض شاشة ترحيب يخصصها التاجر، ويمسح عليها العميل الباركود فيرى الاسم والصورة والسعر بعد الضريبة والعرض الساري والتوفر في الفرع.
 * الإعداد في establishments.settings.price_checker: message_ar وmessage_en وoffers (عروض الأسبوع الجارية) وseconds (العودة للترحيب).
 */
class PriceCheckers
{
    public const DEFAULTS = ['message_ar' => 'امسح باركود المنتج لمعرفة سعره', 'message_en' => 'Scan a product barcode to see its price', 'offers' => true, 'seconds' => 8];

    public static function settings(Establishment $est): array
    {
        $s = (array) data_get($est->settings, 'price_checker', []);

        return [
            'message_ar' => filled($s['message_ar'] ?? null) ? $s['message_ar'] : self::DEFAULTS['message_ar'],
            'message_en' => filled($s['message_en'] ?? null) ? $s['message_en'] : self::DEFAULTS['message_en'],
            'offers' => (bool) ($s['offers'] ?? self::DEFAULTS['offers']),
            'seconds' => max(4, min(30, (int) ($s['seconds'] ?? self::DEFAULTS['seconds']))),
        ];
    }

    /** جهاز جديد بانتظار الربط، أو رمز ربط جديد لجهاز قائم (يفك ربطه السابق) */
    public static function issue(Establishment $est, Branch $branch, string $name, ?PriceChecker $device = null): PriceChecker
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (PriceChecker::where('pair_code', $code)->where('pair_expires_at', '>', now())->exists());

        $device ??= new PriceChecker(['establishment_id' => $est->id]);
        $device->fill([
            'branch_id' => $branch->id, 'name' => $name, 'pair_code' => $code, 'pair_token' => Str::random(40),
            'pair_expires_at' => now()->addMinutes(PriceChecker::TTL_MINUTES), 'secret' => null, 'paired_at' => null,
        ])->save();

        return $device;
    }

    /** الجهاز يكتب الرمز أو يفتح رابط QR: يُربط فورًا ويأخذ secret (مرة واحدة) */
    public static function pair(?string $code, ?string $token, ?string $userAgent): ?PriceChecker
    {
        $q = PriceChecker::query()->whereNull('paired_at')->where('pair_expires_at', '>', now());
        $device = $token ? $q->where('pair_token', $token)->first() : (preg_match('/^\d{6}$/', (string) $code) ? $q->where('pair_code', $code)->first() : null);
        if (! $device) {
            return null;
        }
        $device->update(['secret' => Str::random(48), 'paired_at' => now(), 'last_seen_at' => now(), 'pair_code' => null, 'pair_token' => null,
            'pair_expires_at' => null, 'user_agent' => Str::limit((string) $userAgent, 200, '')]);

        return $device;
    }

    public static function bySecret(string $secret): ?PriceChecker
    {
        $device = PriceChecker::with('branch.establishment')->where('secret', $secret)->whereNotNull('paired_at')->first();

        // الإضافة الموقوفة توقف شاشات أجهزتها كذلك
        return $device && $device->branch && Addons::on($device->branch->establishment, 'price_checker') ? $device : null;
    }

    public static function seen(PriceChecker $device): void
    {
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subSeconds(30))) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    /**
     * الصنف بالباركود (باركود الصنف أو الوحدة أو الرقم أو ملصق الميزان) للفرع: السعر بعد الضريبة، والعرض الساري، والتوفر.
     *
     * @return array<string, mixed>|null
     */
    public static function lookup(PriceChecker $device, string $code): ?array
    {
        $est = $device->branch->establishment;
        $code = trim($code);
        $estId = $est->id;
        $unit = null;
        $weight = null;
        $productId = null;
        if ($code === '') {
            return null;
        }
        $unitRow = DB::table('product_units')->where('establishment_id', $estId)->where('barcode', $code)->first();
        $productId = $unitRow->product_id
            ?? DB::table('product_barcodes')->where('establishment_id', $estId)->where('barcode', $code)->value('product_id')
            ?? Product::where('establishment_id', $estId)->where('sku', $code)->value('id');
        // ملصق الميزان: رقم الصنف والوزن أو السعر في الباركود
        $scaleSettings = ScaleBarcode::settings($est);
        if (! $productId && ($scale = ScaleBarcode::parse($code, $scaleSettings))) {
            $productId = Product::where('establishment_id', $estId)->where('scale_code', $scale['plu'])->value('id');
            $weight = $scaleSettings['mode'] === 'weight' ? $scale['value'] : null;
        }
        $product = $productId ? Product::with('taxRate', 'parent:id,image_path,gallery,option_images')->where('establishment_id', $estId)->where('is_active', true)->find($productId) : null;
        if (! $product) {
            return null;
        }
        $unit = $unitRow ? ProductUnit::find($unitRow->id) : null;
        $branchId = (int) $device->branch_id;
        $price = (float) $product->salePrice($unit, $branchId);
        $vat = (float) (Tax::forSale($product, $est)['vat_rate'] ?? 0);
        $gross = Pricing::line(1, $price, 0, $vat, (bool) $est->prices_include_vat)['line_total'];

        $promo = Promotions::best(Promotions::running($estId, $branchId), $product, 1, $price, (float) ($unit?->factor ?: 1));
        $offer = null;
        if ($promo['promotion'] && $promo['discount'] > 0) {
            $after = Pricing::line(1, $price, (float) $promo['discount'], $vat, (bool) $est->prices_include_vat)['line_total'];
            $offer = ['name' => $promo['promotion']->name, 'price' => round($after, 2), 'saving' => round($gross - $after, 2)];
        } elseif ($promo['promotion']) {
            $offer = ['name' => $promo['promotion']->name, 'price' => null, 'saving' => null]; // عرض بشرط كمية (اشترِ 2…)
        }

        $locations = DB::table('locations')->where('branch_id', $branchId)->where('is_sellable', true)->pluck('id');
        $qty = $product->isStocked() ? (float) DB::table('stock_levels')->whereIn('location_id', $locations)->where('product_id', $product->id)->sum('quantity') : null;
        $device->increment('scans');

        return [
            'name' => $product->name, 'name_en' => $product->name_en, 'image' => $product->imageUrl(),
            'unit' => $unit?->name ?? Product::unitLabel($product->unit),
            'price' => round($gross, 2), 'weight' => $weight, 'total' => $weight ? round($gross * $weight, 2) : null, 'vat_included' => $vat > 0, 'offer' => $offer,
            'stock' => $qty === null ? 'available' : ($qty <= 0 ? 'out' : ($qty < 5 ? 'low' : 'available')),
        ];
    }

    /** عروض الأسبوع على شاشة الترحيب: العروض الجارية في الفرع (حتى 6) */
    public static function offers(PriceChecker $device): array
    {
        if (! self::settings($device->branch->establishment)['offers']) {
            return [];
        }

        return Promotions::running($device->establishment_id, $device->branch_id)->take(6)
            ->map(fn ($p) => ['name' => $p->name, 'ends' => $p->ends_at?->timezone(config('app.display_timezone'))->toDateString()])->values()->all();
    }
}
