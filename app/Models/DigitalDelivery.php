<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تسليم وحدة مبيعة من صنف رقمي: رمز من المخزون، أو ترخيص مولَّد، أو ملف للتحميل.
 * صفحته العامة /dl/{token}، والتحميل برابط موقّع مؤقت وحد لعدد المرات.
 */
class DigitalDelivery extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['license_key'];

    protected function casts(): array
    {
        return ['license_key' => 'encrypted', 'expires_at' => 'datetime', 'opened_at' => 'datetime', 'emailed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(DigitalCode::class, 'digital_code_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** الرمز أو الترخيص المسلَّم (الملف بلا قيمة نصية) */
    public function secret(): ?string
    {
        return match ($this->kind) {
            'codes' => $this->code?->code,
            'license' => $this->license_key,
            default => null,
        };
    }

    public function url(): string
    {
        return \App\Support\StoreDomain::route('digital.show', $this->token, true, $this->establishment);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function downloadsLeft(): ?int
    {
        return $this->max_downloads ? max(0, $this->max_downloads - $this->downloads) : null;
    }

    public function canDownload(): bool
    {
        return $this->kind === 'file' && ! $this->isRevoked() && ! $this->isExpired() && ($this->downloadsLeft() ?? 1) > 0;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isRevoked() => __('ملغى'),
            $this->kind === 'file' && $this->isExpired() => __('انتهى الرابط'),
            $this->kind === 'file' && $this->downloadsLeft() === 0 => __('استُنفد التحميل'),
            $this->opened_at !== null => $this->kind === 'file' ? __('حُمِّل') : __('عُرض'),
            default => __('جاهز'),
        };
    }
}
