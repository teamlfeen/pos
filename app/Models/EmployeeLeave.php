<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLeave extends Model
{
    use HasPublicId;

    /** [الاسم، مدفوعة؟] */
    public const TYPES = [
        'annual' => ['سنوية', true], 'sick' => ['مرضية', true], 'emergency' => ['اضطرارية', true], 'unpaid' => ['بدون راتب', false],
        'maternity' => ['وضع', true], 'hajj' => ['حج', true], 'marriage' => ['زواج', true], 'bereavement' => ['وفاة قريب', true], 'exam' => ['امتحان', true],
    ];

    public const STATUSES = ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمدة', 'rejected' => 'مرفوضة', 'cancelled' => 'ملغاة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type][0] ?? $this->type);
    }

    public function isPaid(): bool
    {
        return self::TYPES[$this->type][1] ?? true;
    }

    public function statusBadge(): string
    {
        return ['approved' => 'badge-good', 'pending' => 'badge-warn', 'rejected' => 'badge-bad'][$this->status] ?? '';
    }
}
