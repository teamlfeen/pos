<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * موعد عميل (TAS-2981): حضوري أو عن بعد (meeting_url)، بانتظار الدفع حتى hold_until إن طُلب عربون،
 * ثم محجوز ← حضر أو لم يحضر، أو ملغي. العربون المدفوع عربون عميل (customer_deposits) يُخصم من فاتورته.
 */
class Appointment extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'pending_payment' => ['بانتظار الدفع', 'badge badge-warn'],
        'booked' => ['محجوز', 'badge'],
        'arrived' => ['حضر', 'badge badge-good'],
        'no_show' => ['لم يحضر', 'badge badge-bad'],
        'cancelled' => ['ملغي', 'badge'],
    ];

    /** الحالات التي تشغل وقت مقدم الخدمة (بانتظار الدفع ما دام وقته محجوزًا) */
    public const BUSY = ['pending_payment', 'booked', 'arrived'];

    public const MODES = ['in_person' => 'حضوري', 'remote' => 'عن بعد'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'hold_until' => 'datetime', 'cancelled_at' => 'datetime',
            'price' => 'decimal:2', 'pay_amount' => 'decimal:2', 'paid' => 'decimal:2', 'vehicles' => 'array',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AppointmentProvider::class, 'appointment_provider_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(BookableService::class, 'bookable_service_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** أوامر الشغل المفتوحة عند استلام سيارات الموعد (TAS-3146) */
    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(CustomerDeposit::class, 'customer_deposit_id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function tone(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }

    /** الموعد لم يُغلق: محجوز أو بانتظار الدفع */
    public function isOpen(): bool
    {
        return in_array($this->status, ['pending_payment', 'booked'], true);
    }

    /** زر الانضمام يعمل من قبل الموعد بعشر دقائق حتى نهايته */
    public function canJoin(): bool
    {
        return $this->mode === 'remote' && $this->meeting_url && $this->status === 'booked'
            && now()->gte($this->starts_at->copy()->subMinutes(10)) && now()->lte($this->ends_at);
    }
}
