<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Shipping\Carriers;
use App\Shipping\Load;
use App\Shipping\Manual;
use App\Shipping\PlatformTorod;
use App\Support\SaudiCities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** شركة شحن مربوطة بمتجر: بيانات الاعتماد (مشفّرة) والسعر المحلي (أساسي + لكل كجم زائد، ومجاني فوق حد) */
class ShippingCarrier extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array', 'settings' => 'array', 'test_mode' => 'boolean', 'is_active' => 'boolean',
            'base_fee' => 'decimal:2', 'base_weight' => 'decimal:2', 'per_kg' => 'decimal:2', 'item_weight' => 'decimal:3', 'free_over' => 'decimal:2',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function displayName(): string
    {
        return $this->label ?: __(Carriers::name($this->code));
    }

    /** الاسم للعميل: الربط السابق بحساب المتجر لدى مجمِّع لا يظهر باسمه (TAS-3388) */
    public function publicName(): string
    {
        return $this->label ?: ($this->code === 'torod' ? __('شركة شحن') : $this->displayName());
    }

    /**
     * موقوفة من المنصة (TAS-2858): أوقفها مشرف المنصة لهذا المتجر، أو أوقف ربط طرود بحسابات المتاجر كلها،
     * أو شحن لفين غير متاح الآن. لا تظهر للعميل حتى تعود، والشحنات القائمة تكمل.
     */
    public function platformStopped(): bool
    {
        return (bool) ($this->settings['platform_stopped'] ?? false)
            || ($this->code === 'torod' && ! PlatformTorod::ownAllowed())
            || ($this->code === PlatformTorod::CODE && ! PlatformTorod::enabled())
            || ($this->viaPlatform() && ! Carriers::providers())
            || ($this->fromCatalog() && ! PlatformCarrier::for($this->code))
            || ($this->connection() === 'contract' && $this->inSettings() && ! PlatformCarrier::contractAllowed($this->code));
    }

    /** أُعدّت من «الإعدادات ← الشحن والتوصيل» لكل متاجر المنشأة (TAS-3760)، بأي طريقة ربط */
    public function inSettings(): bool
    {
        return (bool) ($this->settings['catalog'] ?? false);
    }

    /** طريقة الربط (TAS-3760): platform = عبر لفين من المحفظة، contract = عقد التاجر ومفاتيحه، manual = رقم البوليصة يدويًا */
    public function connection(): string
    {
        return match (true) {
            $this->viaPlatform() => 'platform',
            (bool) ($this->settings['manual'] ?? false), (Carriers::LIST[$this->code][1] ?? Manual::class) === Manual::class => 'manual',
            default => 'contract',
        };
    }

    /** فعّلها التاجر من قائمة شركات المنصة بسعرها (TAS-3723): تكلفة الشحنة سعر المنصة، وتتوقف إذا أوقفتها المنصة */
    public function fromCatalog(): bool
    {
        return (bool) ($this->settings['catalog'] ?? false) && $this->viaPlatform();
    }

    /** تُشحن عبر حساب المنصة (طرود أو OTO خلف الكواليس) لا بحساب المتجر لدى الشركة (TAS-3388) */
    public function viaPlatform(): bool
    {
        return ($this->settings['via'] ?? 'own') === 'platform' && isset(Carriers::MATCH[$this->code]);
    }

    /** مدن تغطيتها (فارغ = كل المدن)، عدا مدن مناطق التوصيل التي اختارت شركات أخرى (TAS-3723) */
    public function covers(?string $city): bool
    {
        $except = $this->zoneExcluded();

        return SaudiCities::covers($this->settings['cities'] ?? null, $city) && ! ($except && SaudiCities::covers($except, $city));
    }

    /** مدن مناطق المتجر التي حددت شركاتها ولم تخترها، ما لم تخدم المدينة منطقة أخرى تقبلها */
    public function zoneExcluded(): array
    {
        $zones = $this->store?->shippingZones ?? collect();
        [$no, $yes] = $zones->partition(fn (OnlineStoreZone $z) => is_array($z->carriers) && ! in_array($this->code, $z->carriers, true));

        return array_values(array_diff($no->flatMap(fn ($z) => $z->cities ?? [])->unique()->all(), $yes->flatMap(fn ($z) => $z->cities ?? [])->all()));
    }

    /** وزن الطلب: أوزان الأصناف المعروفة، وما لا وزن له تقدير بعدد القطع (TAS-3774) */
    public function weightFor(float|Load $pieces): float
    {
        $load = $pieces instanceof Load ? $pieces : new Load($pieces);

        return round(max(0.1, $load->kg + $load->loose * (float) $this->item_weight), 3);
    }

    /** السعر المحلي: الأساسي يشمل base_weight كجم، وكل كجم زائد (مقرّبًا لأعلى) بسعر per_kg، ومجاني فوق free_over */
    public function rateFor(float $subtotal, float $weight): float
    {
        if ($this->free_over !== null && $subtotal >= (float) $this->free_over) {
            return 0.0;
        }
        $extra = max(0, (int) ceil($weight - (float) $this->base_weight - 0.0001));

        return round((float) $this->base_fee + $extra * (float) $this->per_kg, 2);
    }

    /** للعميل في صفحة الإتمام */
    public function payload(float $subtotal, float|Load $pieces): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->publicName(), 'cities' => array_values(array_merge($this->settings['cities'] ?? [], array_map(fn ($c) => SaudiCities::LIST[$c][1] ?? $c, $this->settings['cities'] ?? []))), 'except' => array_values(array_merge($except = $this->zoneExcluded(), array_map(fn ($c) => SaudiCities::LIST[$c][1] ?? $c, $except))), 'fee' => $this->rateFor($subtotal, $this->weightFor($pieces)), 'base' => (float) $this->base_fee, 'eta' => $this->eta];
    }
}
