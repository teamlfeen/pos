<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** إنفاق إعلاني ليوم ومنصة (وحملة اختيارية) لتقرير العائد على الإنفاق (TAS-4162) */
class StoreAdSpend extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        // اليوم نص Y-m-d كما في العمود (cast date يكتب الوقت معه فلا يطابق مدى الأيام في SQLite)
        return ['amount' => 'decimal:2'];
    }
}
