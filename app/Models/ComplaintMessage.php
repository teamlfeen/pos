<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رسالة في شكوى (TAS-3766): من مقدّمها، أو رد المنصة، أو ملاحظة داخلية لا يراها، أو تغيير حالة من النظام */
class ComplaintMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'files' => 'array'];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
