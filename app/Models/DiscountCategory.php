<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** فئة في شبكة بطاقات الخصم (TAS-2984): متاجر، ومطاعم، وطبية بفروعها (عيادات، أسنان، بصريات…) بأيقونة */
class DiscountCategory extends Model
{
    use HasPublicId;

    /** الأيقونات المتاحة: المفتاح ← مسار SVG (24×24 بخط) */
    public const ICONS = [
        'store' => 'M3 9l1.5-5h15L21 9M3 9h18M3 9v11h18V9M9 20v-6h6v6',
        'food' => 'M7 3v8a2 2 0 002 2v8M11 3v8M7 7h4M17 3c-2 0-3 2-3 5s1 4 3 4v9',
        'cafe' => 'M4 8h13v5a6 6 0 01-6 6h-1a6 6 0 01-6-6V8zM17 9h1a3 3 0 010 6h-1M8 3v2M12 3v2',
        'medical' => 'M12 21s-7-4.5-7-11a4 4 0 017-2.6A4 4 0 0119 10c0 6.5-7 11-7 11zM12 9v5M9.5 11.5h5',
        'clinic' => 'M4 21V7l8-4 8 4v14M9 21v-5h6v5M12 8v4M10 10h4',
        'dental' => 'M12 5c-2-2-6-2-7 1-1 3 1 6 1 9 0 3 1 6 2 6s2-4 4-4 3 4 4 4 2-3 2-6 2-6 1-9c-1-3-5-3-7-1z',
        'optics' => 'M2 13a4 4 0 108 0 4 4 0 00-8 0zM14 13a4 4 0 108 0 4 4 0 00-8 0zM10 13h4M2 13l2-7M22 13l-2-7',
        'pharmacy' => 'M10.5 20.5l10-10a4.95 4.95 0 00-7-7l-10 10a4.95 4.95 0 007 7zM8.5 8.5l7 7',
        'lab' => 'M9 3h6M10 3v6L4.5 18.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7 15h10',
        'car' => 'M5 17h14M5 17a2 2 0 104 0M15 17a2 2 0 104 0M3 17v-5l2-5h14l2 5v5M3 12h18',
        'fun' => 'M14.8 9.2a4 4 0 100 5.6M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2',
        'travel' => 'M2 16l20-5-2-3-6 1.5L8 4H6l3 6.5-4.5 1L3 10H2l1 3.5z M3 21h18',
        'hotel' => 'M3 21V5h12v16M15 9h6v12M7 9h2M7 13h2M7 17h2M11 9h2M11 13h2',
        'beauty' => 'M12 3l1.9 5.8H20l-4.9 3.6 1.9 5.8L12 14.6l-4.9 3.6 1.9-5.8L4 8.8h6.1z',
        'fitness' => 'M6 7v10M18 7v10M3 10v4M21 10v4M6 12h12',
        'education' => 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5',
        'home' => 'M3 11l9-7 9 7M5 10v10h14V10',
        'fashion' => 'M8 3l4 3 4-3 5 4-3 3v11H6V10L3 7z',
        'electronics' => 'M7 3h10a1 1 0 011 1v16a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1zM11 18h2',
        'services' => 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.5-2.5z',
    ];

    protected $guarded = ['id'];

    /** قيم الجدول الافتراضية على النموذج الجديد قبل إعادة قراءته */
    protected $attributes = ['is_active' => true, 'icon' => 'store', 'sort' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function partners(): HasMany
    {
        return $this->hasMany(DiscountPartner::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function iconPath(): string
    {
        return self::ICONS[$this->icon] ?? self::ICONS['store'];
    }
}
