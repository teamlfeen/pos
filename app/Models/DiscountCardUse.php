<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** استخدام بطاقة خصم عند شريك (TAS-2984): قيمة الفاتورة والخصم والميزة والفرع ورقم فاتورة الشريك، ويُلغى بلا حذف */
class DiscountCardUse extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bill_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'voided_at' => 'datetime'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(DiscountCard::class, 'discount_card_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(DiscountPartner::class, 'discount_partner_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(DiscountPartnerBranch::class, 'discount_partner_branch_id');
    }

    public function benefit(): BelongsTo
    {
        return $this->belongsTo(DiscountBenefit::class, 'discount_benefit_id');
    }
}
