<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل تغيير بيانات الدخول (TAS-3051): من صاحب الحساب أو من المنصة بسبب */
class AccountChange extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'email' => 'البريد الإلكتروني', 'phone' => 'رقم الجوال', 'password' => 'كلمة المرور', 'name' => 'الاسم',
        'sessions' => 'الخروج من الأجهزة الأخرى', 'password_link' => 'رابط تعيين كلمة المرور', 'verification' => 'رابط توثيق البريد',
        'email_verified' => 'توثيق البريد', 'app_session' => 'إنهاء جلسة التطبيق', 'session' => 'إزالة جهاز',
        'two_factor' => 'التحقق بخطوتين', 'recovery_codes' => 'رموز الاسترداد',
        'passkey' => 'مفتاح مرور جديد', 'passkey_renamed' => 'تسمية مفتاح مرور', 'passkey_removed' => 'حذف مفتاح مرور',
    ];

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    public function label(): string
    {
        return __(self::TYPES[$this->change_type] ?? $this->change_type);
    }

    /** نص التغيير: القديم ثم الجديد (السهم حسب اتجاه النص)، أو القيمة وحدها */
    public function detail(bool $ltr = false): ?string
    {
        if ($this->old_value !== null && $this->new_value !== null) {
            return $this->old_value.($ltr || app()->getLocale() === 'en' ? ' → ' : ' ← ').$this->new_value;
        }

        return $this->new_value ?? $this->old_value;
    }
}
