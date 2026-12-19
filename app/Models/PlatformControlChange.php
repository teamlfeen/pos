<?php

namespace App\Models;

use App\Platform\PosControls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل ضوابط المنصة لنقطة البيع والتأجير (TAS-3020): القيمة قبل وبعد {locked, value} */
class PlatformControlChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_value' => 'array', 'new_value' => 'array'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    public function label(): string
    {
        return __(PosControls::CONTROLS[$this->control]['label'] ?? $this->control);
    }

    public function before(): string
    {
        return PosControls::stateLabel($this->control, $this->old_value);
    }

    public function after(): string
    {
        return PosControls::stateLabel($this->control, $this->new_value);
    }
}
