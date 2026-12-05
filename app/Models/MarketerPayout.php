<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب سحب رصيد مسوّق: تعتمده المنصة وتحوّله، أو ترفضه فتعود عمولاته قابلة للسحب */
class MarketerPayout extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'بانتظار التحويل', 'paid' => 'محوَّل', 'rejected' => 'مرفوض'];

    public const TONES = ['pending' => 'badge-warn', 'paid' => 'badge-good', 'rejected' => 'badge-bad'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function marketer(): BelongsTo
    {
        return $this->belongsTo(Marketer::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(MarketerCommission::class);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
