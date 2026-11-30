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
        return ['is_active' => 'boolean'];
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

    public function url(OnlineStore $store): string
    {
        return StoreDomain::route('store.page', [$store->slug, $this->slug]);
    }
}
