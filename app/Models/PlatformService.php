<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** خدمة من المنصة تُشترى مرة مقابل تنفيذ (TAS-3147): إعلانات لفين، ترويج المتجر… بباقات يحددها فريق المنصة */
class PlatformService extends Model
{
    public const MEASURES = ['days' => 'مدة الحملة (أيام)', 'views' => 'عدد الظهور'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function packages(): HasMany
    {
        return $this->hasMany(PlatformServicePackage::class)->orderBy('sort')->orderBy('id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function about(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en ? $this->description_en : $this->description;
    }

    /** وصف كمية الباقة: «7 أيام» أو «5,000 ظهور» */
    public function quantityLabel(int $qty): string
    {
        return $this->measure === 'views'
            ? __(':n ظهور', ['n' => number_format($qty)])
            : __(match (true) { $qty === 1 => 'يوم واحد', $qty === 2 => 'يومان', $qty <= 10 => ':n أيام', default => ':n يومًا' }, ['n' => $qty]);
    }
}
