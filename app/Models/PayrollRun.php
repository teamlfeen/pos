<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use HasPublicId;

    public const STATUSES = ['draft' => 'مسودة', 'approved' => 'معتمد', 'paid' => 'مصروف'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function statusBadge(): string
    {
        return ['paid' => 'badge-good', 'approved' => 'badge-warn'][$this->status] ?? '';
    }

    public function monthLabel(): string
    {
        return self::monthName($this->month);
    }

    public static function monthName(string $month): string
    {
        $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
        [$y, $m] = explode('-', $month);

        return $months[(int) $m - 1].' '.$y;
    }
}
