<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/** طلب صاحب بيانات: حذف أو نسخة أو تصحيح (نظام حماية البيانات الشخصية) */
class DataRequest extends Model
{
    use HasPublicId;

    public const TYPES = ['delete' => 'حذف بياناتي', 'export' => 'نسخة من بياناتي', 'correct' => 'تصحيح بياناتي', 'other' => 'استفسار عن بياناتي'];

    public const STATUSES = ['new' => 'جديد', 'done' => 'نُفّذ', 'rejected' => 'مرفوض'];

    /** المهلة النظامية للرد (أيام) */
    public const REPLY_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
