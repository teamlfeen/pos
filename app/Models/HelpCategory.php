<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قسم في مركز المساعدة (TAS-3748): «البدء»، و«نقطة البيع»، و«الشحن والتوصيل»… بترتيب تحدده المنصة */
class HelpCategory extends Model
{
    /** أيقونات الأقسام (مسارات SVG بخط 24×24) */
    public const ICONS = [
        'rocket' => 'M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2M9 15l-3-3c1-4 4.5-8 12-9-.9 7.5-5 11-9 12zM14.5 9.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z',
        'pos' => 'M4 4h16v10H4zM8 18h8M12 14v4M7 8h4',
        'store' => 'M4 9l1.5-5h13L20 9M4 9v11h16V9M4 9h16M9 20v-6h6v6',
        'truck' => 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z',
        'wallet' => 'M3 7h18v12H3zM3 7l3-3h12l3 3M16 13h2',
        'box' => 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
        'badge' => 'M12 3l2.5 2 3.2-.3.6 3.1 2.7 1.8-1.3 2.9 1.3 2.9-2.7 1.8-.6 3.1-3.2-.3L12 21l-2.5-2-3.2.3-.6-3.1L3 14.4l1.3-2.9L3 8.6l2.7-1.8.6-3.1 3.2.3zM9 12l2 2 4-4',
        'user' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 20c0-3.3 3.6-6 8-6s8 2.7 8 6',
        'chart' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'book' => 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM4 5v16M8 7h7',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class)->orderBy('sort')->orderBy('id');
    }

    public function published(): HasMany
    {
        return $this->articles()->where('status', HelpArticle::PUBLISHED);
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function about(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en ? $this->description_en : $this->description;
    }

    public function iconPath(): string
    {
        return self::ICONS[$this->icon] ?? self::ICONS['book'];
    }
}
