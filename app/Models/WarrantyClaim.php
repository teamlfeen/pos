<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مطالبة ضمان على صنف مبيع (TAS-3447) */
class WarrantyClaim extends Model
{
    public const RESOLUTIONS = ['repair' => 'إصلاح', 'replace' => 'استبدال بجهاز جديد', 'agent' => 'إرسال إلى الوكيل'];

    public const TERMS = ['restart' => 'ضمان جديد من تاريخ المطالبة', 'continue' => 'إكمال المدة المتبقية'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['claimed_on' => 'date', 'previous_ends_on' => 'date', 'ends_on' => 'date'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class, 'invoice_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolutionLabel(): string
    {
        return __(self::RESOLUTIONS[$this->resolution] ?? $this->resolution);
    }

    public function termLabel(): string
    {
        return __(self::TERMS[$this->term] ?? $this->term);
    }
}
