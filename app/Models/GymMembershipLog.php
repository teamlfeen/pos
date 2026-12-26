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
        return ['ends_before' => DateOnly::class, 'ends_after' => DateOnly::class, 'days' => 'integer', 'reversed_at' => 'datetime', 'meta' => 'array'];
    }

    /** نص السطر بلغة العارض: سطر النظام من قالبه في meta (TAS-3622)، وملاحظة الموظف كما كتبها */
    public function noteText(): ?string
    {
        $meta = (array) $this->meta;
        if (! isset($meta['t'])) {
            return $this->note;
        }
        $args = array_diff_key($meta, ['t' => 1, 'perk' => 1]);
        if (array_key_exists('name', $args)) {
            $perk = isset($meta['perk']) ? ($this->membership?->perks[$meta['perk']] ?? null) : null;
            $args['name'] = ($perk ? \App\Services\GymMemberships::localized($perk, 'name') : null) ?? $args['name'];
        }

        return __($meta['t'], $args);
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
