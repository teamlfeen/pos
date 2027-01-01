<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخة منشورة من ثيم (TAS-3757): لقطة التصميم كما نُشر، للاستعادة */
class StoreThemeVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(StoreTheme::class, 'store_theme_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
