<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** نوع سلفة خاص بالمنشأة: طريقة الاستقطاع وحدودها، ومن يملك صرفها */
class AdvanceType extends Model
{
    use HasPublicId;

    public const MODES = ['month_end' => 'تُستقطع كاملة من راتب الشهر', 'installments' => 'أقساط شهرية'];

    /** الأنواع الجاهزة لكل منشأة (تُنشأ عند أول استخدام) */
    public const DEFAULTS = [
        ['name' => 'سلفة آخر الشهر', 'mode' => 'month_end', 'max_salary_percent' => 50, 'sort' => 1],
        ['name' => 'سلفة بالأقساط', 'mode' => 'installments', 'max_installments' => 12, 'sort' => 2],
        ['name' => 'سلفة استثنائية', 'mode' => 'installments', 'max_installments' => 24, 'manager_only' => true, 'sort' => 3],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['manager_only' => 'boolean', 'is_active' => 'boolean', 'max_amount' => 'decimal:2', 'max_salary_percent' => 'decimal:2'];
    }

    /** كل أنواع المنشأة مرتبة، وتُنشأ الجاهزة إن لم يوجد شيء */
    public static function forEstablishment(int $establishmentId): Collection
    {
        if (! self::where('establishment_id', $establishmentId)->exists()) {
            foreach (self::DEFAULTS as $d) {
                self::create(['establishment_id' => $establishmentId] + $d);
            }
        }

        return self::where('establishment_id', $establishmentId)->orderBy('sort')->orderBy('id')->get();
    }

    /** الأنواع المتاحة لهذا المستخدم في نافذة الصرف */
    public static function availableTo(User $user): Collection
    {
        $special = $user->can('advance-special');

        return self::forEstablishment($user->establishment_id)->filter(fn ($t) => $t->is_active && ($special || ! $t->manager_only))->values();
    }

    public function maxInstallments(): int
    {
        return $this->mode === 'month_end' ? 1 : (int) ($this->max_installments ?: \App\Services\AdvanceService::MAX_INSTALLMENTS);
    }

    /** وصف الحدود في سطر */
    public function rules(): string
    {
        return collect([
            __(self::MODES[$this->mode] ?? $this->mode),
            $this->mode === 'installments' && $this->max_installments ? __('حتى :n قسط', ['n' => $this->max_installments]) : null,
            $this->max_amount ? __('بحد :amount', ['amount' => number_format((float) $this->max_amount, 2)]) : null,
            $this->max_salary_percent ? __('بحد :p% من الراتب', ['p' => (float) $this->max_salary_percent]) : null,
            $this->manager_only ? __('للمدير فقط') : null,
        ])->filter()->join(' · ');
    }

    /** الصيغة التي يقرؤها سكربت النافذة */
    public function forJs(): array
    {
        return ['id' => $this->id, 'mode' => $this->mode, 'max_inst' => $this->maxInstallments(), 'max_amount' => $this->max_amount ? (float) $this->max_amount : null,
            'max_pct' => $this->max_salary_percent ? (float) $this->max_salary_percent : null, 'rules' => $this->rules()];
    }
}
