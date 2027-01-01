<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** نداء واحد لنفاذ (TAS-3073): النوع والمسار (proxy عبر خادم لفين، أو direct) والنتيجة والمدة، بلا أجسام ولا أسرار. يُحذف بعد 90 يومًا */
class NafathCall extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $fillable = ['action', 'via', 'status', 'error', 'duration_ms'];

    public function ok(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }
}
