<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** الملف الطبي للعميل (TAS-2979): رقم الملف، والهوية، والحساسية والأمراض المزمنة والأدوية */
class PatientProfile extends Model
{
    public const ID_TYPES = ['national' => 'هوية وطنية', 'iqama' => 'إقامة', 'passport' => 'جواز سفر', 'border' => 'رقم حدود'];

    public const BLOOD = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** المهنة بمفاتيح نفيس (CodeSystem occupation، TAS-3063) */
    public const OCCUPATIONS = [
        'business' => 'أعمال حرة', 'administration' => 'عمل إداري', 'education' => 'تعليم', 'medical field' => 'القطاع الصحي', 'military' => 'عسكري',
        'skilled worker' => 'عامل ماهر', 'oil industries' => 'صناعة النفط', 'agriculture' => 'زراعة', 'marine' => 'عمل بحري', 'student' => 'طالب',
        'housewife' => 'ربة منزل', 'unemployed' => 'بلا عمل', 'others' => 'أخرى', 'unknown' => 'غير معروفة',
    ];

    /** الحالة الاجتماعية برموز HL7 v3-MaritalStatus */
    public const MARITAL = ['S' => 'أعزب', 'M' => 'متزوج', 'D' => 'مطلق', 'W' => 'أرمل', 'U' => 'غير محددة'];

    protected $guarded = ['id'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
