<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مجموعة إضافات للصنف (الحجم، الإضافات، بدون…): min_select = 0 اختيارية، وmax_select = null بلا حد */
class ModifierGroup extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'min_select' => 'integer', 'max_select' => 'integer'];
    }

    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class)->orderBy('sort')->orderBy('id');
    }

    /** الأصناف المربوطة، ومنها الصنف الأب ذو الأحجام (يُستبعد عادةً بنطاق templates) فتنطبق المجموعة على كل أحجامه */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modifier_group')->withoutGlobalScope('templates');
    }

    /** وصف القاعدة للعرض: «إجباري · خيار واحد»، «اختياري · حتى 3»… */
    public function ruleLabel(): string
    {
        $need = $this->min_select > 0 ? ($this->min_select > 1 ? __('إجباري (:n على الأقل)', ['n' => $this->min_select]) : __('إجباري')) : __('اختياري');
        $max = $this->max_select === 1 ? __('خيار واحد') : ($this->max_select ? __('حتى :n', ['n' => $this->max_select]) : __('بلا حد'));

        return $need.' · '.$max;
    }
}
