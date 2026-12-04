<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طلب عميل من صفحة السيارة (TAS-2931): تجربة قيادة، أو طلب تمويل، أو نقل السيارة إلى فرعه.
 * يصل إلى لوحة التاجر (سيارات المعرض ← الطلبات) ويتابعه الموظف بحالته.
 */
class VehicleLead extends Model
{
    use HasPublicId;

    public const KINDS = ['test_drive' => 'تجربة قيادة', 'finance' => 'طلب تمويل', 'transfer' => 'نقل إلى فرع', 'quote' => 'طلب عرض سعر'];

    public const STATUSES = ['new' => 'جديد', 'contacted' => 'تم التواصل', 'scheduled' => 'مُجدول', 'done' => 'مكتمل', 'cancelled' => 'ملغى'];

    /** الحالات المفتوحة التي تُعدّ في شارة القائمة */
    public const OPEN = ['new', 'contacted', 'scheduled'];

    public const TIMES = ['morning' => 'صباحًا', 'afternoon' => 'ظهرًا', 'evening' => 'مساءً'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'preferred_on' => 'date'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('templates');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'variant_id')->withoutGlobalScope('templates');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
