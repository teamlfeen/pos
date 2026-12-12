<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * نقطة في شبكة شركة الشحن (TAS-3370): فرع، أو مركز فرز، أو نقطة استلام لدى شريك، أو خزانة ذكية بخاناتها.
 * hub_id = مركز الفرز الذي تتبعه النقطة (تُجمع شحناتها فيه)، وservices = ما تقبله النقطة من SERVICES.
 */
class ServicePoint extends Model
{
    use HasPublicId;

    public const TYPES = ['branch' => 'فرع', 'hub' => 'مركز فرز', 'point' => 'نقطة استلام', 'locker' => 'خزانة ذكية'];

    public const SERVICES = ['dropoff' => 'إيداع الشحنات', 'pickup' => 'استلام العميل', 'returns' => 'المرتجعات', 'cod' => 'الدفع عند الاستلام'];

    /** أيام ساعات العمل (0 = الأحد) */
    public const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    protected $guarded = ['id'];

    protected $hidden = ['device_token'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['hours' => 'array', 'services' => 'array', 'is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'max_weight' => 'float', 'hold_days' => 'integer'];
    }

    /** الاسم بلغة الواجهة: الإنجليزي إن وُجد وكانت الواجهة غير عربية */
    public function displayName(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->name_en) ? $this->name_en : $this->name;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(self::class, 'hub_id');
    }

    public function compartments(): HasMany
    {
        return $this->hasMany(LockerCompartment::class)->orderBy('size')->orderBy('code');
    }

    public function typeLabel(): string
    {
        return Str::ucfirst(__(self::TYPES[$this->type] ?? $this->type));
    }

    /** الخزانة تعمل على مدار الساعة؛ وغيرها بساعاتها (بلا ساعات = غير محددة) */
    public function alwaysOpen(): bool
    {
        return $this->type === 'locker' || (bool) ($this->hours['always'] ?? false);
    }

    public function offers(string $service): bool
    {
        return in_array($service, $this->services ?? [], true);
    }

    public function mapUrl(): ?string
    {
        return $this->lat !== null && $this->lng !== null ? 'https://www.google.com/maps?q='.$this->lat.','.$this->lng : null;
    }
}
