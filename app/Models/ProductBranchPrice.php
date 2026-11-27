<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductBranchPrice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }
}
