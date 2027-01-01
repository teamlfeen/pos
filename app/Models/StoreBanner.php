<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بنر إعلاني في مكان يختاره التاجر (TAS-2838)، مع عدّاد الظهور والنقر */
class StoreBanner extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const PLACEMENTS = [
        'home' => 'الصفحة الرئيسية',
        'category_top' => 'أعلى صفحة القسم',
        'category_grid' => 'بين المنتجات في القسم',
        'product' => 'صفحة المنتج',
        'cart' => 'السلة',
    ];

    /** الأماكن التي يُختار لها قسم (بلا قسم = كل الأقسام أو كل المنتجات) */
    public const CATEGORY_PLACEMENTS = ['category_top', 'category_grid', 'product'];

    public const TARGETS = [
        'none' => 'بلا رابط',
        'product' => 'منتج',
        'category' => 'قسم',
        'promotion' => 'عرض ترويجي',
        'page' => 'صفحة من صفحات المتجر',
        'url' => 'رابط',
    ];

    /** نوع البنر (TAS-2878): عادي للمتجر، أو إعلان مدفوع لمعلن، أو إعلان شراء مسبق لمنتج لم يصل */
    public const KINDS = [
        'free' => 'عادي (مجاني)',
        'paid' => 'إعلان مدفوع',
        'preorder' => 'إعلان شراء مسبق',
    ];

    public const MAX_PER_STORE = 40;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'after_row' => 'integer', 'impressions' => 'integer', 'clicks' => 'integer', 'ad_price' => 'decimal:2'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** نسبة النقر إلى الظهور (%) أو null قبل أول ظهور */
    public function ctr(): ?float
    {
        return $this->impressions > 0 ? round($this->clicks * 100 / $this->impressions, 1) : null;
    }

    /** الحالة للتاجر: active | scheduled | ended | off */
    public function state(?string $now = null): string
    {
        $now ??= now('Asia/Riyadh')->format('Y-m-d H:i');

        return match (true) {
            ! $this->is_active => 'off',
            filled($this->ends_at) && $this->ends_at <= $now => 'ended',
            filled($this->starts_at) && $this->starts_at > $now => 'scheduled',
            default => 'active',
        };
    }

    public function text(string $field): ?string
    {
        return app()->isLocale('en') && filled($this->{$field.'_en'}) ? $this->{$field.'_en'} : $this->{$field};
    }

    public function imageUrl(OnlineStore $store, bool $mobile = false): string
    {
        return StoreDomain::route('store.promo-image', [$store->slug, basename($mobile && $this->image_mobile ? $this->image_mobile : $this->image)]);
    }

    /** رابط النقر: يمر على عدّاد النقرات ثم يحوّل إلى الوجهة؛ null = بنر بلا رابط */
    public function clickUrl(OnlineStore $store): ?string
    {
        return $this->target_type === 'none' ? null : StoreDomain::route('store.promo-click', [$store->slug, $this->public_id]);
    }
}
