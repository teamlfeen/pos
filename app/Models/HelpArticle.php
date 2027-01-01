<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * مقالة في مركز المساعدة (TAS-3748). النص Markdown بالعربية وترجمته الإنجليزية، والأسئلة الشائعة [{q,a,q_en,a_en}]،
 * والدول (null = كل الدول)، والشاشات أسماء مسارات لوحة التاجر أو بادئاتها (settings.shipping) فتظهر المقالة في «تحتاج مساعدة؟».
 */
class HelpArticle extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const STATUSES = [self::DRAFT => 'مسودة', self::PUBLISHED => 'منشورة'];

    /** الدول التي قد تخصها المقالة */
    public const COUNTRIES = ['SA' => 'السعودية', 'AE' => 'الإمارات', 'KW' => 'الكويت', 'BH' => 'البحرين', 'QA' => 'قطر', 'OM' => 'عُمان'];

    /** أسباب «غير مفيدة» */
    public const REASONS = ['unclear' => 'الشرح غير واضح', 'outdated' => 'المعلومات قديمة أو لا تطابق النظام', 'missing' => 'لم أجد ما أبحث عنه', 'other' => 'سبب آخر'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['faqs' => 'array', 'countries' => 'array', 'screens' => 'array', 'is_featured' => 'boolean', 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HelpCategory::class, 'help_category_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(HelpFeedback::class);
    }

    /** المنشورة في قسم مفعّل */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('status', self::PUBLISHED)->whereHas('category', fn ($c) => $c->where('is_active', true));
    }

    public function isLive(): bool
    {
        return $this->status === self::PUBLISHED && $this->category?->is_active;
    }

    private function en(): bool
    {
        return app()->getLocale() === 'en';
    }

    public function label(): string
    {
        return $this->en() && $this->title_en ? $this->title_en : $this->title;
    }

    public function intro(): ?string
    {
        return $this->en() && $this->summary_en ? $this->summary_en : $this->summary;
    }

    public function text(): string
    {
        return $this->en() && $this->body_en ? $this->body_en : $this->body;
    }

    /** الأسئلة الشائعة بلغة العرض: [[السؤال، الجواب]] */
    public function questions(): array
    {
        return collect($this->faqs ?? [])->map(fn ($f) => $this->en() && ! empty($f['q_en']) ? [$f['q_en'], $f['a_en'] ?? ''] : [$f['q'] ?? '', $f['a'] ?? ''])
            ->filter(fn ($f) => $f[0] !== '' && $f[1] !== '')->values()->all();
    }

    /** نسبة «مفيدة» من التقييمات، أو null بلا تقييم */
    public function helpfulRate(): ?int
    {
        $n = $this->helpful_yes + $this->helpful_no;

        return $n ? (int) round($this->helpful_yes * 100 / $n) : null;
    }

    /** دقائق القراءة التقريبية (200 كلمة في الدقيقة) */
    public function readMinutes(): int
    {
        // العدّ بالمسافات: Str::wordCount لا يعرف الحروف العربية فيعدّ كل حرف كلمة
        $text = trim(strip_tags($this->text().' '.collect($this->questions())->flatten()->implode(' ')));

        return max(1, (int) ceil(count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)) / 200));
    }

    /** رابط تضمين الفيديو (يوتيوب أو فيميو فقط) أو null */
    public function embedUrl(): ?string
    {
        $u = (string) $this->video_url;
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $u, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $u, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
