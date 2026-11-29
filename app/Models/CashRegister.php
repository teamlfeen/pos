<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashRegister extends Model
{
    use HasPublicId;

    /** صناديق المستخدم: صناديق فروعه، ومنها المسموحة له فقط إن رُبط بصناديق محددة */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        $query->whereIn('branch_id', $user->branchIds());
        if ($ids = $user->allowedRegisterIds()) {
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_locked' => 'boolean', 'auto_print' => 'boolean', 'locked_at' => 'datetime'];
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'cash_account_id');
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(PaymentTerminal::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(RegisterSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(RegisterSession::class)->whereNull('closed_at')->latestOfMany();
    }
}
