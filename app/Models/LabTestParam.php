<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * معيار في تحليل (الهيموغلوبين، والسكر…) بوحدته وقيمه المرجعية.
 * ranges = [{sex: null|male|female, age_min, age_max (بالسنوات، والحد الأعلى غير مشمول), low, high, text}]، ويُختار أدقها للمريض.
 */
class LabTestParam extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ranges' => 'array'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }
}
