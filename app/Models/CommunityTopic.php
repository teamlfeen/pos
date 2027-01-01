<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * موضوع في المجتمع (TAS-3768): نص عادي بأسطره، وحتى 4 صور (مسارات على قرص local)، ووسوم «,وسم,وسم,».
 * الكاتب تاجر (user_id) أو فريق المنصة (platform_admin_id). المغلق لا يقبل ردودًا جديدة.
 */
class CommunityTopic extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['images' => 'array', 'is_pinned' => 'boolean', 'closed_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CommunityCategory::class, 'community_category_id');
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

    public function replies(): HasMany
    {
        return $this->hasMany(CommunityReply::class);
    }

    public function bestReply(): BelongsTo
    {
        return $this->belongsTo(CommunityReply::class, 'best_reply_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(CommunityReport::class);
    }

    /** @return list<string> */
    public function tagList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->tags), fn ($t) => $t !== ''));
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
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

    /** المعرّف المقروء في الرابط (يبقى بالحروف العربية) */
    public function slug(): string
    {
        return Str::limit(Str::slug($this->title, '-', null), 80, '') ?: 'topic';
    }

    /** مقتطف للوصف والقوائم */
    public function excerpt(int $len = 160): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', $this->body)), $len);
    }
}
