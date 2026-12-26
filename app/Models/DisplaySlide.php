<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * شريحة في شاشة العرض (TAS-3379). config حسب النوع:
 * media: path (menu-media/…)، kind image|video، fit cover|contain
 * promotion: promotion_id
 * category: category_id، layout list|grid، per_page
 * text: title، title_en، body، body_en، bg (null = لون المتجر)
 */
class DisplaySlide extends Model
{
    use HasPublicId;

    public const TYPES = ['media' => 'بنر: صورة أو فيديو', 'promotion' => 'عرض أو خصم', 'category' => 'أصناف تصنيف بأسعارها', 'text' => 'نص ترويجي'];

    public const LAYOUTS = ['list' => 'قائمة أسعار', 'grid' => 'منيو بالصور'];

    public const MIN_SECONDS = 3;

    public const MAX_SECONDS = 120;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['config' => 'array', 'is_active' => 'boolean', 'seconds' => 'integer', 'sort' => 'integer'];
    }

    public function screen(): BelongsTo
    {
        return $this->belongsTo(DisplayScreen::class, 'display_screen_id');
    }

    public function conf(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }
}
