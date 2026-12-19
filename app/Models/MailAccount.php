<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حساب بريد للمنشأة (branch_id فارغ) أو لفرع بعينه: SMTP للإرسال وIMAP للاستقبال */
class MailAccount extends Model
{
    use HasPublicId;

    /** قوالب الإعداد: الخادم والمنفذ والتشفير لكل مزود، وملاحظة كلمة مرور التطبيق */
    public const PROVIDERS = [
        'gmail' => ['label' => 'Google (Gmail / Workspace)', 'smtp' => ['smtp.gmail.com', 587, 'tls'], 'imap' => ['imap.gmail.com', 993, 'ssl'],
            'hint' => 'فعّل التحقق بخطوتين في حساب Google ثم أنشئ «كلمة مرور تطبيق» من myaccount.google.com/apppasswords واستخدمها هنا.'],
        'microsoft' => ['label' => 'Microsoft 365 / Outlook', 'smtp' => ['smtp.office365.com', 587, 'tls'], 'imap' => ['outlook.office365.com', 993, 'ssl'],
            'hint' => 'يجب أن يكون «SMTP المصادق» مفعّلًا للحساب في مركز إدارة Microsoft 365، ومع التحقق بخطوتين استخدم كلمة مرور تطبيق.'],
        'zoho' => ['label' => 'Zoho Mail', 'smtp' => ['smtp.zoho.com', 465, 'ssl'], 'imap' => ['imap.zoho.com', 993, 'ssl'],
            'hint' => 'فعّل وصول IMAP من إعدادات Zoho Mail، ومع التحقق بخطوتين استخدم كلمة مرور خاصة بالتطبيق.'],
        'yahoo' => ['label' => 'Yahoo Mail', 'smtp' => ['smtp.mail.yahoo.com', 465, 'ssl'], 'imap' => ['imap.mail.yahoo.com', 993, 'ssl'],
            'hint' => 'أنشئ كلمة مرور تطبيق من إعدادات أمان حساب Yahoo.'],
        'icloud' => ['label' => 'iCloud Mail', 'smtp' => ['smtp.mail.me.com', 587, 'tls'], 'imap' => ['imap.mail.me.com', 993, 'ssl'],
            'hint' => 'أنشئ كلمة مرور خاصة بالتطبيق من appleid.apple.com.'],
        'smtp' => ['label' => 'مزود آخر (SMTP/IMAP)', 'smtp' => ['', 587, 'tls'], 'imap' => ['', 993, 'ssl'],
            'hint' => 'بيانات الخادم من مزود البريد أو الاستضافة (cPanel، Plesk، Hostinger…).'],
    ];

    public const ENCRYPTIONS = ['ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'none' => 'بلا تشفير'];

    public const SCOPES = ['related' => 'ردود رسائلنا ورسائل العملاء والموردين المسجلين فقط', 'all' => 'كل رسائل صندوق الوارد'];

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'imap_enabled' => 'boolean',
            'is_active' => 'boolean',
            'tested_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** حساب الإرسال لمستند في فرع: بريد الفرع إن وُجد، وإلا بريد المنشأة */
    public static function for(int $establishmentId, ?int $branchId = null): ?self
    {
        $accounts = self::active()->where('establishment_id', $establishmentId)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)))
            ->get();

        return $accounts->firstWhere('branch_id', $branchId) ?? $accounts->firstWhere('branch_id', null);
    }

    public function label(): string
    {
        return $this->from_name.' <'.$this->from_address.'>';
    }
}
