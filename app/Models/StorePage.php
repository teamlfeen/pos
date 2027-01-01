<?php

namespace App\Models;

use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صفحة يكتبها التاجر في متجره (TAS-2785): نص بفقرات، وعنوان ونص بالإنجليزية اختياريان */
class StorePage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'blocks' => 'array', 'show_in' => 'array', 'hide_chrome' => 'boolean'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function label(): string
    {
        return app()->isLocale('en') && filled($this->title_en) ? $this->title_en : $this->title;
    }

    public function text(): string
    {
        return app()->isLocale('en') && filled($this->body_en) ? $this->body_en : $this->body;
    }

    /**
     * أقسام الصفحة (TAS-2837) بعد التطبيع؛ الصفحة القديمة بنصها فقط تصير قسم «نص منسّق» واحدًا
     *
     * @return list<array>
     */
    public function sections(): array
    {
        $blocks = \App\Services\StorePageBlocks::normalize($this->blocks ?? []);
        if (! $blocks && filled($this->body)) {
            $blocks = \App\Services\StorePageBlocks::normalize([['type' => 'rich', 'text' => $this->body, 'text_en' => $this->body_en, 'style' => ['pad' => 'sm']]]);
        }

        return $blocks;
    }

    /** وصف الصفحة لمحركات البحث: أول نص فيها */
    public function summary(): string
    {
        // بمتغيرات النصوص بعد ملئها (TAS-3771)؛ صفحة المعاينة غير المحفوظة بلا متجر
        $blocks = $this->store ? \App\Support\StorePageVars::fill($this->sections(), $this->store) : $this->sections();
        foreach ($blocks as $b) {
            foreach (['text', 'title'] as $k) {
                if ($t = \App\Services\StorePageBlocks::t($b, $k)) {
                    return \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags(\Illuminate\Support\Str::markdown($t, ['html_input' => 'strip']))), 155);
                }
            }
        }

        return $this->label();
    }

    public function shownIn(string $place): bool
    {
        return in_array($place, (array) $this->show_in, true);
    }

    public function url(OnlineStore $store): string
    {
        return StoreDomain::route('store.page', [$store->slug, $this->slug]);
    }
}
