<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** نداء واحد لبوابة دفع لفين (TAS-2851): الطريقة والمسار والنتيجة وRequest-Id، بلا أجسام ولا أسرار. يُحذف بعد 90 يومًا */
class LfeenPaymentCall extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $fillable = ['mode', 'method', 'path', 'status', 'code', 'request_id', 'duration_ms'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }
}
