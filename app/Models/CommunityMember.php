<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ملف التاجر في المجتمع (TAS-3768): الاسم الظاهر الذي يختاره (لا اسم المنشأة)، وحظر الكتابة بسببه */
class CommunityMember extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['banned_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }
}
