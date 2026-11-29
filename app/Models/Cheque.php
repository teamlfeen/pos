<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** شيك مستلم (تحت التحصيل) أو صادر، مربوط بسند القبض/الصرف */
class Cheque extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'تحت التحصيل', 'collected' => 'محصّل', 'bounced' => 'مرتد', 'cancelled' => 'ملغي'];

    /** تسميات الحالة للشيك الصادر */
    public const OUT_STATUSES = ['pending' => 'لم يُصرف بعد', 'collected' => 'مصروف من البنك', 'bounced' => 'مرتد', 'cancelled' => 'ملغي'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_date' => 'date:Y-m-d', 'settled_on' => 'date:Y-m-d', 'bounced_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    /** الشيك المرتد اللي هذا إعادة تقديمه */
    public function representedFrom(): BelongsTo
    {
        return $this->belongsTo(Cheque::class, 'represented_from_id');
    }

    public function representation(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Cheque::class, 'represented_from_id');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(ChequeBook::class, 'cheque_book_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'bank_account_id')->withTrashed();
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class, 'account_transfer_id');
    }

    /** المحصّل الميداني اللي استلم ورقة الشيك */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** الورقة لسه مع المحصّل (ما تسلّمت للمكتب) */
    public function isWithCollector(): bool
    {
        return $this->holder_id !== null && $this->received_at === null;
    }

    public function scopeWithCollector($q)
    {
        return $q->whereNotNull('holder_id')->whereNull('received_at');
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function statusLabel(): string
    {
        return __(($this->direction === 'out' ? self::OUT_STATUSES : self::STATUSES)[$this->status] ?? $this->status);
    }

    /** تحت التحصيل وتاريخه فات */
    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_date->lt(now(config('app.display_timezone'))->startOfDay());
    }

    /** وصف قصير للكشف والطباعة */
    public function summary(): string
    {
        return __('شيك :number — :bank — استحقاق :date', ['number' => $this->number, 'bank' => $this->bank_name, 'date' => $this->due_date->format('Y-m-d')]);
    }
}
