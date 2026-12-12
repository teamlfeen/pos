<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** فحص في دليل المختبر أو الأشعة (TAS-2982): تحليل بمعاييره وقيمه المرجعية، أو فحص أشعة بقالب تقرير، أو باقة من فحوص */
class LabTest extends Model
{
    use HasPublicId;

    public const KINDS = ['lab' => 'تحليل', 'radiology' => 'أشعة', 'panel' => 'باقة'];

    public const SAMPLES = ['blood' => 'دم', 'serum' => 'مصل', 'plasma' => 'بلازما', 'urine' => 'بول', 'stool' => 'براز', 'swab' => 'مسحة', 'saliva' => 'لعاب', 'other' => 'أخرى'];

    public const MODALITIES = ['xray' => 'أشعة سينية', 'us' => 'موجات صوتية', 'ct' => 'أشعة مقطعية', 'mri' => 'رنين مغناطيسي', 'mammo' => 'تصوير الثدي', 'dexa' => 'كثافة العظام', 'echo' => 'إيكو القلب', 'other' => 'أخرى'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function params(): HasMany
    {
        return $this->hasMany(LabTestParam::class)->orderBy('sort')->orderBy('id');
    }

    /** فحوص الباقة */
    public function tests(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'lab_panel_tests', 'panel_id', 'test_id')->orderBy('sort')->orderBy('name');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }
}
