<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** محاولة إرسال واحدة للهيئة (إبلاغ/اعتماد) */
class ZatcaSubmission extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['warnings' => 'array', 'errors' => 'array'];
    }
}
