<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * مجموعة إضافات للصنف (الحجم، الإضافات، بدون…): min_select = 0 اختيارية، وmax_select = null بلا حد.
 * allow_qty (TAS-3640): يتكرر الخيار بعدد (بكج 6 حبات: كلاسيك 2، ماربل 3…)، والحدّان على مجموع الأعداد.
 */
class ModifierGroup extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'allow_qty' => 'boolean', 'min_select' => 'integer', 'max_select' => 'integer'];
    }

    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class)->with('item')->orderBy('sort')->orderBy('id');
    }

    /** الأصناف المربوطة، ومنها الصنف الأب ذو الأحجام (يُستبعد عادةً بنطاق templates) فتنطبق المجموعة على كل أحجامه */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modifier_group')->withoutGlobalScope('templates');
    }

    /** نوع الاختيار للعرض والتعديل: خيار واحد أو متعدد */
    public function kind(): string
    {
        return $this->max_select === 1 && ! $this->allow_qty ? 'single' : 'multiple';
    }

    /**
     * قواعد المجموعة من مدخلات النافذة أو أداة المساعد: kind (single|multiple، وبدونه يُستنتج من max_select كالنموذج القديم)،
     * وrequired، وmin_select وmax_select للمتعدد، وallow_qty للمتعدد فقط. بلا تكرار لا يزيد الحدّان عن عدد الخيارات.
     *
     * @return array{min_select: int, max_select: ?int, allow_qty: bool}
     */
    public static function rules(array $d, int $options): array
    {
        $max = isset($d['max_select']) && $d['max_select'] !== '' ? (int) $d['max_select'] : null;
        $kind = $d['kind'] ?? ($max === 1 ? 'single' : 'multiple');
        $required = ! empty($d['required']);
        if ($kind === 'single') {
            return ['min_select' => $required ? 1 : 0, 'max_select' => 1, 'allow_qty' => false];
        }
        $qty = ! empty($d['allow_qty']);
        $min = $required ? max(1, (int) ($d['min_select'] ?? 1)) : 0;
        if (! $qty && $max && $max > $options) {
            $max = $options;
        }
        if (! $qty && $min > $options) {
            throw ValidationException::withMessages(['min_select' => __('الحد الأدنى أكبر من عدد الخيارات. فعّل «يتكرر الخيار بعدد» أو أضف خيارات.')]);
        }
        if ($max && $min > $max) {
            throw ValidationException::withMessages(['min_select' => __('الحد الأدنى أكبر من الحد الأقصى.')]);
        }

        return ['min_select' => $min, 'max_select' => $max, 'allow_qty' => $qty];
    }

    /** وصف القاعدة للعرض: «إجباري · خيار واحد»، «اختياري · حتى 3»، «اختر 6 · بالعدد»… */
    public function ruleLabel(): string
    {
        if ($this->allow_qty && $this->min_select > 0 && $this->min_select === $this->max_select) {
            return __('اختر :n', ['n' => $this->min_select]).' · '.__('بالعدد');
        }
        $need = $this->min_select > 0 ? ($this->min_select > 1 ? __('إجباري (:n على الأقل)', ['n' => $this->min_select]) : __('إجباري')) : __('اختياري');
        $max = $this->max_select === 1 ? __('خيار واحد') : ($this->max_select ? __('حتى :n', ['n' => $this->max_select]) : __('بلا حد'));

        return $need.' · '.$max.($this->allow_qty ? ' · '.__('بالعدد') : '');
    }
}
