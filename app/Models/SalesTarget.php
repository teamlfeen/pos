<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesTarget extends Model
{
    protected $fillable = ['establishment_id', 'branch_id', 'month', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
