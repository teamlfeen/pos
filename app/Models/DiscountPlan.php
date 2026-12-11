<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** خطة عضوية في بطاقات الخصم (TAS-2984): المدة بالأشهر والسعر وعدد البطاقات (العائلية)، وتُباع بصنف خدمة */
class DiscountPlan extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    /** قيم الجدول الافتراضية على النموذج الجديد قبل إعادة قراءته */
    protected $attributes = ['is_active' => true, 'members' => 1, 'months' => 12, 'sort' => 0];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'renewable' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(DiscountCard::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }
}
