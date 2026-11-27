<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** عميل أو مورد (فرد أو شركة) */
class Party extends Model
{
    use SoftDeletes;

    public const KINDS = ['individual' => 'فرد', 'company' => 'شركة'];

    protected $guarded = ['id'];

    protected $hidden = ['statement_token'];

    protected function casts(): array
    {
        return [
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'address' => 'array',
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'balance' => 'decimal:2',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** قائمة أسعار العميل: الخاصة به، وإلا قائمة مجموعته */
    public function priceListId(): ?int
    {
        return $this->price_list_id ?: ($this->customer_group_id ? CustomerGroup::whereKey($this->customer_group_id)->value('price_list_id') : null);
    }

    /** رابط كشف الحساب العام، أو null لو ما انشارك */
    public function statementUrl(): ?string
    {
        return $this->statement_token ? route('parties.public-statement', $this->statement_token) : null;
    }

    /** ينشئ رابط الكشف (أو يبدّله برمز جديد فيبطل القديم) */
    public function issueStatementToken(): string
    {
        $this->forceFill(['statement_token' => Str::random(40)])->save();

        return $this->statementUrl();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
