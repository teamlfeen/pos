<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Establishment extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'settings' => 'array',
            'addons' => 'array',
            'vat_rate' => 'decimal:2',
            'prices_include_vat' => 'boolean',
        ];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function locations(): HasManyThrough
    {
        return $this->hasManyThrough(Location::class, Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function financialAccounts(): HasMany
    {
        return $this->hasMany(FinancialAccount::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** قيم نافذة المنشأة (dlg-est) */
    public function formValues(): array
    {
        return $this->only(['name', 'name_en', 'brand_name', 'vat_number', 'cr_number'])
            + collect(['city', 'district', 'street', 'building_number', 'additional_number', 'postal_code', 'short_address', 'business_category_en', 'note'])
                ->mapWithKeys(fn ($k) => ['address['.$k.']' => $this->address[$k] ?? ''])->all();
    }
}
