<?php

namespace App\Models;

use App\Support\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب التاجر فتح فئة نشاط مقفلة (TAS-2972): pending ← approved (تُضاف الفئة إلى المسموح) أو rejected بسبب */
class SectorRequest extends Model
{
    public const STATUSES = ['pending' => 'بانتظار المراجعة', 'approved' => 'مقبول', 'rejected' => 'مرفوض'];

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

    public function sectorLabel(): string
    {
        return __(ActivityCatalog::SECTORS[$this->sector]['label'] ?? $this->sector);
    }
}
