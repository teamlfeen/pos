<?php

namespace App\Models;

use App\Shipping\Carriers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * شركة شحن في قائمة المنصة (TAS-3723): المنصة تفعّلها وتحدد سعرين، سعر المنصة (ما يُخصم من محفظة التاجر للشحنة)
 * وسعر البيع المقترح للعميل. الأساسي يشمل base_weight كجم، وكل كجم زائد بسعره. التاجر يفعّل منها ما يتعامل معه بسعره.
 */
class PlatformCarrier extends Model
{
    protected $guarded = ['id'];

    /** أنواع خدمة الشحن بترتيب عرضها للتاجر: key => [الاسم، الوصف، الأيقونة] */
    public const SERVICES = [
        'fast' => ['شحن سريع', 'توصيل في اليوم نفسه أو التالي داخل المدن الرئيسية.', 'clock'],
        'standard' => ['شحن اعتيادي', 'توصيل إلى كل مدن المملكة خلال أيام العمل المعتادة.', 'truck'],
        'economy' => ['شحن اقتصادي', 'أقل تكلفة للطلبات غير العاجلة، والاستلام من نقاط وخزائن.', 'tag'],
        'cold' => ['شحن مبرّد', 'نقل الأغذية والأدوية بدرجة حرارة مضبوطة.', 'box'],
        'international' => ['شحن دولي', 'شحن إلى دول الخليج والعالم.', 'arrows'],
    ];

    /** النوع الافتراضي لكل شركة حتى تغيّره المنصة (غير المذكورة: اعتيادي) */
    public const SERVICE_DEFAULTS = ['barq' => 'fast', 'fastlo' => 'fast', 'spl' => 'economy', 'redbox' => 'economy', 'prolo' => 'cold', 'dhl' => 'international'];

    public function serviceKey(): string
    {
        return isset(self::SERVICES[$this->service]) ? $this->service : (self::SERVICE_DEFAULTS[$this->code] ?? 'standard');
    }

    public static function serviceName(string $key): string
    {
        return __(self::SERVICES[$key][0] ?? $key);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'cost' => 'decimal:2', 'cost_per_kg' => 'decimal:2', 'price' => 'decimal:2', 'price_per_kg' => 'decimal:2', 'base_weight' => 'decimal:2', 'free_packaging' => 'boolean', 'own_allowed' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** كل الشركات الفعلية التي يمكن شحنها عبر حساب المنصة، المحفوظة وغيرها (غير المحفوظة موقوفة) */
    public static function board(): Collection
    {
        $saved = self::query()->get()->keyBy('code');

        return new Collection(collect(array_keys(Carriers::MATCH))
            ->map(fn ($code) => $saved[$code] ?? new self(['code' => $code, 'is_active' => false, 'base_weight' => 1]))
            ->sortBy(fn (self $c) => [! $c->is_active, $c->sort ?: 999, array_search($c->code, array_keys(Carriers::MATCH), true)])
            ->values()->all());
    }

    /** ما فعّلته المنصة للتجار */
    public static function catalog(): Collection
    {
        return self::query()->where('is_active', true)->whereIn('code', array_keys(Carriers::MATCH))->orderBy('sort')->orderBy('id')->get();
    }

    public static function for(string $code): ?self
    {
        return self::query()->where('code', $code)->where('is_active', true)->first();
    }

    /** شركات يربطها التاجر بعقده ومفاتيح حسابه لديها (TAS-3760): ربط آلي بالواجهة، والمنصة تسمح به لكل شركة أو توقفه */
    public static function contractCodes(): array
    {
        return array_values(array_filter(array_keys(Carriers::MATCH), fn ($code) => (Carriers::LIST[$code][2] ?? []) !== []));
    }

    public static function contractAllowed(string $code): bool
    {
        return in_array($code, self::contractCodes(), true) && ! self::query()->where('code', $code)->where('own_allowed', false)->exists();
    }

    public function name(): string
    {
        return __(Carriers::name($this->code));
    }

    private function extraKg(float $weight): int
    {
        return max(0, (int) ceil($weight - (float) $this->base_weight - 0.0001));
    }

    /** سعر ثابت للشحنة مهما كان وزنها (لا سعر للكجم الإضافي) */
    public function flat(): bool
    {
        return ! (float) $this->cost_per_kg;
    }

    /** سعر المنصة لشحنة بوزن معيّن */
    public function costFor(float $weight): float
    {
        return round((float) $this->cost + $this->extraKg($weight) * (float) $this->cost_per_kg, 2);
    }
}
