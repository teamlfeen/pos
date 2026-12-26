<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** خبر من المنصة للتجار (TAS-3767): يُكتب من /admin بصورة ووسم ورابط، ويظهر في تبويب «الأخبار» بصندوق الدعم مع حالة القراءة لكل مستخدم */
class PlatformNews extends Model
{
    protected $table = 'platform_news';

    /** الوسوم بترتيب العرض في النموذج */
    public const TAGS = ['feature' => 'ميزة جديدة', 'improvement' => 'تحسين', 'update' => 'تحديث', 'offer' => 'عرض خاص', 'event' => 'فعالية', 'notice' => 'تنبيه'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(PlatformNewsRead::class);
    }

    /** المنشور الذي حان وقته */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_published', true)->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** الخبر غير المقروء لهذا المستخدم */
    public function scopeUnreadBy(Builder $q, User $u): Builder
    {
        return $q->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $u->id));
    }

    public function label(): string
    {
        return ! Locales::rtl() && $this->title_en ? $this->title_en : $this->title;
    }

    public function text(): string
    {
        return ! Locales::rtl() && $this->body_en ? $this->body_en : $this->body;
    }

    public function tagLabel(): string
    {
        return __(self::TAGS[$this->tag] ?? $this->tag);
    }
}
