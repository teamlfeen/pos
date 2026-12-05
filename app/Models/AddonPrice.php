<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * نموذج تسعير الإضافة يحدده مشرف المنصة (TAS-2882): مجانية، أو شراء لمرة واحدة بسعر، أو اشتراك شهري و/أو سنوي،
 * مع فترة تجربة اختيارية للمدفوعة.
 */
class AddonPrice extends Model
{
    protected $guarded = ['id'];

    public const MODELS = ['free' => 'مجانية', 'once' => 'شراء لمرة واحدة', 'recurring' => 'اشتراك شهري أو سنوي'];

    protected function casts(): array
    {
        return ['price_once' => 'decimal:2', 'price_monthly' => 'decimal:2', 'price_yearly' => 'decimal:2', 'trial_days' => 'integer',
            'available_before' => 'datetime', 'keep_subscribers' => 'boolean', 'allow_trial' => 'boolean'];
    }

    /** سعر المدة حسب النموذج (صفر = غير متاحة): once للشراء مرة واحدة، وmonthly/yearly للاشتراك */
    public function price(string $cycle): float
    {
        return match (true) {
            $this->model === 'once' && $cycle === 'once' => (float) $this->price_once,
            $this->model === 'recurring' && in_array($cycle, ['monthly', 'yearly'], true) => (float) $this->{'price_'.$cycle},
            default => 0.0,
        };
    }
}
