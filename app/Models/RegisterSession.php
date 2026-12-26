<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** وردية صندوق */
class RegisterSession extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'totals' => 'array',
            'opening_denominations' => 'array',
        ];
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * رقم تقرير الوردية (TAS-3705): Z-<رمز الصندوق>-<تسلسل الوردية في الصندوق>، مثل Z-POS1-00012.
     * التسلسل لكل صندوق فلا يكشف عدد ورديات المنصة، والرمز غير اللاتيني يُستبدل برقم الصندوق ليُقرأ في الباركود.
     */
    public function zNumber(): string
    {
        $code = (string) $this->cashRegister?->code;
        $code = preg_match('/^[A-Za-z0-9-]{1,12}$/', $code) ? strtoupper($code) : 'R'.$this->cash_register_id;
        $seq = static::where('cash_register_id', $this->cash_register_id)->where('id', '<=', $this->id)->count();

        return 'Z-'.$code.'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }
}
