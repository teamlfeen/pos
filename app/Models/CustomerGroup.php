<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مجموعة عملاء (جملة، شركات، موظفين…) لها قائمة أسعار افتراضية */
class CustomerGroup extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }
}
