<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** عقد إيجار مقر الفرع: الإيجار السنوي ودورية الدفع، وجدول دفعات يُدفع كل منها مصروفًا مقدمًا يُطفأ شهريًا على الفرع */
class BranchLease extends Model
{
    use HasPublicId;

    /** الدورية => عدد أشهر الدفعة */
    public const FREQUENCIES = ['monthly' => 1, 'quarterly' => 3, 'semiannual' => 6, 'annual' => 12];

    public const FREQUENCY_LABELS = ['monthly' => 'شهري', 'quarterly' => 'ربع سنوي', 'semiannual' => 'نصف سنوي', 'annual' => 'سنوي'];

    public const STATUSES = ['active' => 'ساري', 'ended' => 'منتهٍ'];

    protected $guarded = ['id'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'auto_renew' => 'boolean',
            'annual_rent' => 'decimal:2', 'security_deposit' => 'decimal:2', 'annual_increase' => 'decimal:2',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BranchLeasePayment::class)->orderBy('seq');
    }

    public function frequencyLabel(): string
    {
        return __(self::FREQUENCY_LABELS[$this->frequency] ?? $this->frequency);
    }

    public function periodMonths(): int
    {
        return self::FREQUENCIES[$this->frequency] ?? 12;
    }

    /** آخر موعد لإشعار المؤجر بعدم التجديد */
    public function noticeBy(): Carbon
    {
        return $this->ends_on->copy()->subDays($this->notice_days);
    }

    public function daysLeft(): int
    {
        return (int) now(config('app.display_timezone'))->startOfDay()->diffInDays($this->ends_on, false);
    }

    /** حالة العقد للعرض: [مفتاح، لون، نص] */
    public function state(): array
    {
        if ($this->status === 'ended') {
            return ['ended', '', __('منتهٍ')];
        }
        $left = $this->daysLeft();

        return match (true) {
            $left < 0 => ['expired', 'bad', __('انتهت مدته')],
            $left <= $this->notice_days + 30 => ['soon', 'warn', __('ينتهي بعد :n يوم', ['n' => $left])],
            default => ['active', 'good', __('ساري')],
        };
    }

    public function formValues(): array
    {
        return $this->only(['party_id', 'landlord_name', 'landlord_id_number', 'landlord_phone', 'landlord_iban', 'contract_number', 'ejar_number',
            'annual_rent', 'frequency', 'notice_days', 'security_deposit', 'annual_increase', 'notes', 'status'])
            + ['starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString(), 'auto_renew' => (int) $this->auto_renew];
    }
}
