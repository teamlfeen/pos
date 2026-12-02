<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طلب تسجيل متجر على مراحل (TAS-2919): البيانات ← رمز الجوال ← رابط البريد ← كلمة المرور ← طريقة الإعداد ← الإعداد.
 * لا يُنشأ المتجر ولا المستخدم إلا في الخطوة الأخيرة (App\Platform\Signup::complete).
 */
class SignupRequest extends Model
{
    public const STEPS = ['details', 'phone', 'email', 'password', 'method', 'setup'];

    public const LABELS = [
        'details' => 'بياناتك',
        'phone' => 'الجوال',
        'email' => 'البريد',
        'password' => 'كلمة المرور',
        'method' => 'الطريقة',
        'setup' => 'التجهيز',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'phone_code_hash', 'email_token_hash'];

    protected function casts(): array
    {
        return [
            'phone_code_sent_at' => 'datetime', 'phone_verified_at' => 'datetime',
            'email_sent_at' => 'datetime', 'email_verified_at' => 'datetime', 'completed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** الخطوة التي يقف عندها الطلب (يُستأنف منها) */
    public function step(): string
    {
        return match (true) {
            $this->phone_verified_at === null => 'phone',
            $this->email_verified_at === null => 'email',
            $this->password === null => 'password',
            $this->setup_method === null => 'method',
            default => 'setup',
        };
    }

    /** رقم الخطوة الحالية من 1 */
    public function stepNumber(?string $step = null): int
    {
        return array_search($step ?? $this->step(), self::STEPS, true) + 1;
    }

    /** الجوال مخفي الوسط: 05••••••33 (معزول الاتجاه ليُقرأ من اليسار داخل النص العربي) */
    public function maskedPhone(): string
    {
        return "\u{2066}".substr($this->phone, 0, 2).str_repeat('•', max(0, strlen($this->phone) - 4)).substr($this->phone, -2)."\u{2069}";
    }

    public function maskedEmail(): string
    {
        [$user, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

        return "\u{2066}".mb_substr($user, 0, 2).str_repeat('•', max(1, mb_strlen($user) - 2)).'@'.$domain."\u{2069}";
    }
}
