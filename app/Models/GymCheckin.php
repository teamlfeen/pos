<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** محاولة دخول عند الاستقبال (TAS-3615): المسموح والمرفوض بسببه، والزيارة تُحسب مرة في اليوم */
class GymCheckin extends Model
{
    public const UPDATED_AT = null;

    public const REASONS = ['expired' => 'العضوية منتهية', 'frozen' => 'العضوية مجمّدة', 'cancelled' => 'العضوية ملغاة', 'upcoming' => 'العضوية لم تبدأ بعد',
        'exhausted' => 'استُنفدت الزيارات', 'branch' => 'الباقة لا تشمل هذا الفرع', 'gender' => 'الفرع مخصص للجنس الآخر', 'tier' => 'الباقة لا تشمل فئة هذه الصالة', 'facility' => 'الباقة لا تشمل هذا المرفق', 'code' => 'رمز الدخول منتهي، اطلب من المشترك تحديثه', 'unknown' => 'لا توجد عضوية بهذا الرمز'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['allowed' => 'boolean', 'counted' => 'boolean'];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(GymMembership::class, 'gym_membership_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
