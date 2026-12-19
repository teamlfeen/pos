<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/** تذكير للتاجر يسجله المساعد الذكي ويظهر في ملخص اليوم (TAS-3627) */
class MerchantReminder extends Model
{
    use HasPublicId;

    public const PRIORITIES = ['high' => 'عالية', 'medium' => 'متوسطة', 'low' => 'منخفضة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /** متأخر: لم يُنجز وفات موعده */
    public function overdue(): bool
    {
        return ! $this->done_at && $this->due_at && $this->due_at->lt(now());
    }
}
