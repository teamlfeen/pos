<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * خيار داخل مجموعة إضافات، بسعر إضافي على سعر الصنف (0 = بلا زيادة، مثل «بدون بصل»)،
 * ومكوّن اختياري: صنف مخزني يُخصم بالكمية quantity (بوحدته الأساسية) عن كل وحدة مبيعة.
 * وقد يكون الخيار صنفًا من المتجر (item_id، TAS-3647): اسمه وصورته منه ويتزامنان معه، ويُخفى عند إيقافه.
 */
class ModifierOption extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'quantity' => 'decimal:4', 'max_qty' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    /** صورة الخيار (تصميم الباقة، TAS-2934): رابط عام لأن الخيارات تظهر في المتجر */
    public function imageUrl(): ?string
    {
        if ($this->image) {
            return route('modifier-image', ['file' => substr($this->image, strlen('modifier-options/'))]);
        }

        return $this->item_id ? $this->item?->imageUrl() : null;
    }

    /** صنف المتجر الذي يمثله الخيار */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'item_id');
    }

    /** خيار من صنف موقوف أو غير متاح حاليًا: لا يُعرض للاختيار */
    public function isOut(): bool
    {
        return $this->item_id !== null && (! $this->item || ! $this->item->is_active || $this->item->isUnavailable());
    }

    /** اسم الصنف ينتقل إلى خياراته عند تعديله */
    public static function syncFromItem(Product $p): void
    {
        static::query()->where('item_id', $p->id)->update(['name' => mb_substr((string) $p->name, 0, 80), 'name_en' => $p->name_en ? mb_substr($p->name_en, 0, 80) : null]);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
