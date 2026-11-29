<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** دفتر شيكات لحساب بنكي: الأوراق من first_number إلى last_number، والتالي next_number */
class ChequeBook extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withTrashed();
    }

    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class);
    }

    public function remaining(): int
    {
        return max(0, (int) $this->last_number - (int) $this->next_number + 1);
    }

    public function format(int $n): string
    {
        return str_pad((string) $n, (int) $this->digits, '0', STR_PAD_LEFT);
    }

    public function label(): string
    {
        return $this->account?->name.' · '.$this->format((int) $this->first_number).'–'.$this->format((int) $this->last_number);
    }
}
