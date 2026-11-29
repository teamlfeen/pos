<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ورقة فسح: رقم ثابت لكل (فاتورة، مكان صرف)، وعدد مرات الطباعة يميّز النسخة المكررة */
class ReleaseSlip extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_printed_at' => 'datetime', 'last_printed_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
