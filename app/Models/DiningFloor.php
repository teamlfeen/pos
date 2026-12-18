<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طابق في صالة الفرع (الأرضي، الأول، السطح…) فيه أقسام الطاولات (TAS-3616) */
class DiningFloor extends Model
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

    public function sections(): HasMany
    {
        return $this->hasMany(DiningSection::class)->orderBy('sort')->orderBy('id');
    }

    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }

    /** الاسم بلغة الواجهة: الإنجليزي إن وُجد */
    public function label(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->name_en) ? $this->name_en : __($this->name);
    }
}
