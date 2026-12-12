<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** شارة يضيفها التاجر في ذيل متجره (TAS-2962): صورة أو شعار، ونص، ورابط اختياري. منفصلة عن شارات التوثيق المعتمدة من المنصة */
class StoreBadge extends Model
{
    public const MAX = 12;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function label(): string
    {
        return app()->isLocale('en') && $this->title_en ? $this->title_en : $this->title;
    }

    public function caption(): ?string
    {
        return app()->isLocale('en') && $this->subtitle_en ? $this->subtitle_en : $this->subtitle;
    }
}
