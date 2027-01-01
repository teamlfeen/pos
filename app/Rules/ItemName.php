<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * اسم الصنف كما تشترطه هيئة الزكاة لوصف الصنف في الفاتورة (BT-153):
 * ثلاثة أحرف على الأقل، وفيه حرف واحد على الأقل (لا رقم أو باركود وحده).
 */
class ItemName implements ValidationRule
{
    public static function ok(?string $name): bool
    {
        $name = trim((string) $name);

        return mb_strlen($name) >= 3 && preg_match('/\p{L}/u', $name) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! self::ok($value)) {
            $fail(__('اكتب اسمًا واضحًا للصنف من ثلاثة أحرف على الأقل وفيه حرف واحد على الأقل، فهيئة الزكاة تشترط ذلك في وصف الصنف بالفاتورة.'));
        }
    }
}
