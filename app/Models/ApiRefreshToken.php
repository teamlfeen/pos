<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بصمة رفرش توكن لجلسة API (TAS-3066): used_at = استُبدل، واستخدامه مرة أخرى يلغي الجلسة */
class ApiRefreshToken extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ApiSession::class, 'api_session_id');
    }
}
