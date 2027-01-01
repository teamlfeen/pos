<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\CategoryTree;
use App\Support\CategoryIcons;
use App\Support\ProductImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

class Category extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tourist_excluded' => 'boolean', 'depth' => 'integer'];
    }

    /** الشجرة (TAS-2798): كل إنشاء أو تغيير للأب من أي مكان يحدّث جدول الإغلاق، والحلقة مرفوضة قبل الحفظ */
    protected static function booted(): void
    {
        static::creating(function (Category $c) {
            CategoryTree::assertParent($c, $c->parent_id);
            $c->depth = $c->parent_id ? (int) static::whereKey($c->parent_id)->value('depth') + 1 : 0;
        });
        static::created(fn (Category $c) => CategoryTree::attach($c));
        static::updating(function (Category $c) {
            if ($c->isDirty('parent_id')) {
                CategoryTree::assertParent($c, $c->parent_id);
            }
        });
        static::updated(function (Category $c) {
            if ($c->wasChanged('parent_id')) {
                CategoryTree::move($c, $c->parent_id);
            }
        });
        static::deleted(fn (Category $c) => ProductImage::deleteCategoryImage($c->image_path));
    }

    /** التصنيف وكل فروعه (استعلام فرعي لـ whereIn) */
    public static function subtree(int $id): Builder
    {
        return CategoryTree::subtree($id);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? route('categories.image', basename($this->image_path)) : null;
    }

    /** أيقونة التصنيف SVG (TAS-2914)، فارغة إن لم تُختر */
    public function iconSvg(string $class = 'size-6'): HtmlString
    {
        return CategoryIcons::svg($this->icon, $class);
    }

    /** الاسم بلغة العرض (الإنجليزي إن وُجد) */
    public function label(): string
    {
        return app()->getLocale() !== 'ar' && $this->name_en ? $this->name_en : $this->name;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
