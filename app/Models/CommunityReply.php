<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رد على موضوع في المجتمع (TAS-3768): من تاجر أو من فريق المنصة (شارة «فريق لفين») */
class CommunityReply extends Model
{
    protected $guarded = ['id'];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(CommunityTopic::class, 'community_topic_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** ملف الكاتب في المجتمع (اسمه الظاهر) */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CommunityMember::class, 'user_id', 'user_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    public function byTeam(): bool
    {
        return $this->platform_admin_id !== null;
    }

    /** الاسم الظاهر: اسم العضو الذي اختاره، أو الاسم الأول لعضو فريق المنصة، ولا يظهر اسم المنشأة أبدًا */
    public function authorName(): string
    {
        if ($this->byTeam()) {
            return $this->admin ? strtok((string) $this->admin->name, ' ') : __('فريق لفين');
        }

        return $this->member?->display_name ?? __('عضو سابق');
    }
}
