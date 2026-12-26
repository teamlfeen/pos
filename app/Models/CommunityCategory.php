<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قسم في مجتمع تجار لفين (TAS-3768): «البداية»، و«نقطة البيع»، و«الاقتراحات»… بترتيب تحدده المنصة */
class CommunityCategory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function topics(): HasMany
    {
        return $this->hasMany(CommunityTopic::class);
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function about(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en ? $this->description_en : $this->description;
    }
}
