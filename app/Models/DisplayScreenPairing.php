<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رمز ربط تلفزيون بشاشة عرض (TAS-3939): يظهر على /tv، ويكتبه التاجر في لوحة التحكم، فيتحول التلفزيون إلى /tv/{token} */
class DisplayScreenPairing extends Model
{
    /** مدة صلاحية الرمز الظاهر على التلفزيون (يتجدد وحده بعدها) */
    public const TTL_MINUTES = 15;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'paired_at' => 'datetime'];
    }

    public function screen(): BelongsTo
    {
        return $this->belongsTo(DisplayScreen::class, 'display_screen_id');
    }

    public function isOpen(): bool
    {
        return ! $this->display_screen_id && $this->expires_at->isFuture();
    }
}
