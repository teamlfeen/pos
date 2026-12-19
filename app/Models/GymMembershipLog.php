<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل عمليات العضوية (TAS-3615): الإنشاء، والتمديد، والتعويض، والتجميد وفكّه، والإلغاء */
class GymMembershipLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['created' => 'اشتراك جديد', 'extended' => 'تمديد', 'compensated' => 'أيام تعويض', 'frozen' => 'تجميد', 'unfrozen' => 'فك التجميد',
        'cancelled' => 'إلغاء', 'reactivated' => 'إعادة تفعيل', 'returned' => 'مرتجع تمديد',
        'pt_used' => 'جلسة مدرب', 'pt_returned' => 'إعادة جلسة مدرب', 'perk_used' => 'خدمة مجانية'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ends_before' => DateOnly::class, 'ends_after' => DateOnly::class, 'days' => 'integer', 'reversed_at' => 'datetime'];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(GymMembership::class, 'gym_membership_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(GymPlan::class, 'gym_plan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
