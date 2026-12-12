<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رابط معاينة (TAS-3176): حساب معاينة لنشاط بمرفقاته، يُدخل إليه مباشرة حتى انتهاء المدة أو الإيقاف */
class PreviewLink extends Model
{
    /** ما يُرفق بالحساب */
    public const ATTACHMENTS = ['store' => 'متجر إلكتروني', 'menu' => 'منيو إلكتروني', 'menu_order' => 'منيو إلكتروني بالطلب'];

    /** مدد جاهزة (أيام)، أو تاريخ يختاره الأدمن */
    public const DURATIONS = ['day' => ['يوم', 1], 'week' => ['أسبوع', 7], 'month' => ['شهر', 30]];

    /** المسوّق (TAS-3182): مدة يوم أو أسبوع، وعدد محدود من الروابط الصالحة معًا */
    public const MARKETER_DURATIONS = ['day', 'week'];

    public const MARKETER_ACTIVE = 10;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'expires_at' => 'datetime', 'disabled_at' => 'datetime', 'last_visit_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'created_by');
    }

    public function marketer(): BelongsTo
    {
        return $this->belongsTo(Marketer::class);
    }

    /** الصالحة الآن */
    public function scopeActive($q)
    {
        return $q->whereNull('disabled_at')->where('expires_at', '>', now());
    }

    /** active | disabled | expired */
    public function state(): string
    {
        return $this->disabled_at ? 'disabled' : ($this->expires_at->isPast() ? 'expired' : 'active');
    }

    /** التوقيع: مشتق من مفتاح التطبيق وسر الرابط، فلا يُخمَّن، ويتغير إن تغيّر السر */
    public function signature(): string
    {
        return substr(hash_hmac('sha256', 'preview|'.$this->id.'|'.$this->secret, (string) config('app.key')), 0, 40);
    }

    public function url(): string
    {
        return route('preview.enter', ['link' => $this->id, 'sig' => $this->signature()]);
    }
}
