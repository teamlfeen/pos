<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل طلبات الواجهة البرمجية العامة (TAS-3371): الطريقة والمسار والحالة والمدة ورمز الخطأ، ويُحفظ 90 يومًا */
class ApiRequest extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'replayed' => 'boolean'];
    }

    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(90));
    }
}
