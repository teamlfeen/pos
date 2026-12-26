<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ثيم المتجر (TAS-3757): نسخة مسمّاة من التصميم، مسودة أو منشورة، ولها سجل نسخ منشورة للاستعادة */
class StoreTheme extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const STATUSES = ['draft' => 'مسودة', 'published' => 'منشور'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'published_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StoreThemeVersion::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
