<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قسم داخل طابق (الصالة، الجلسات الخارجية، الخاص، VIP…) له نوع تورثه طاولاته (TAS-3616) */
class DiningSection extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(DiningFloor::class, 'dining_floor_id');
    }

    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }

    public function label(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->name_en) ? $this->name_en : __($this->name);
    }
}
