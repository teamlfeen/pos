<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** إطفاء شهر من مصروف مقدم: قيد مصروف ← مصروفات مدفوعة مقدمًا بتاريخ أول الشهر */
class PrepaidAmortization extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_early_close' => 'boolean'];
    }

    public function prepaid(): BelongsTo
    {
        return $this->belongsTo(PrepaidExpense::class, 'prepaid_expense_id');
    }

    public function date(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->month.'-01', config('app.display_timezone'))->startOfDay();
    }
}
