<?php

namespace App\Models;

use App\Support\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طلب التاجر في نشاطه: فتح فئة مقفلة (sector، TAS-2972)، أو إضافة نشاط أو تغيير نوعه أو إيقافه بعد إنشاء المنشأة (add|change|stop، TAS-3141).
 * pending ← approved (يُطبَّق) أو rejected بسبب.
 */
class SectorRequest extends Model
{
    public const STATUSES = ['pending' => 'بانتظار المراجعة', 'approved' => 'مقبول', 'rejected' => 'مرفوض'];

    public const TYPES = ['sector' => 'فتح فئة', 'add' => 'إضافة نشاط', 'change' => 'تغيير النشاط', 'stop' => 'إيقاف نشاط'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** وصف الطلب في سطر: «إضافة نشاط: مقهى»، «تغيير النشاط: بقالة ← مقهى»، «إيقاف نشاط: بقالة»، «فتح فئة: المطاعم» */
    public function summary(): string
    {
        $kind = fn (?string $k) => __(Activity::kindLabel($k)).(($this->type === 'add' && filled($this->name) && $this->name !== Activity::kindLabel($k)) ? ' · '.$this->name : '');

        return __(self::TYPES[$this->type] ?? self::TYPES['sector']).': '.match ($this->type) {
            'add' => $kind($this->kind),
            'change' => __(Activity::kindLabel($this->from_kind)).' '.__('←').' '.$kind($this->kind), // السهم يتبع اتجاه اللغة
            'stop' => __(Activity::kindLabel($this->from_kind)),
            default => $this->sectorLabel(),
        };
    }

    public function sectorLabel(): string
    {
        return __(ActivityCatalog::SECTORS[$this->sector]['label'] ?? $this->sector);
    }
}
