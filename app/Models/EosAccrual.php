<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EosAccrual extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['wage' => 'decimal:2', 'service_years' => 'decimal:3', 'entitlement' => 'decimal:2', 'opening' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(EosRun::class, 'eos_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
