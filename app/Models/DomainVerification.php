<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إثبات ملكية نطاق المتجر لمنصة خارجية (TAS-3281): وسم meta يُحقن في رأس الصفحات، أو ملف يُخدم في جذر النطاق،
 * أو سجل TXT يضيفه التاجر لدى مزوّد نطاقه الخاص. المنطق والفحص في App\Support\DomainOwnership.
 */
class DomainVerification extends Model
{
    use HasPublicId;

    /** المنصة => [الاسم، اسم وسم meta المعتاد أو null] */
    public const PLATFORMS = [
        'meta' => ['Meta (فيسبوك وإنستغرام)', 'facebook-domain-verification'],
        'google' => ['Google Search Console', 'google-site-verification'],
        'merchant_center' => ['Google Merchant Center', 'google-site-verification'],
        'tiktok' => ['TikTok', 'tiktok-developers-site-verification'],
        'snapchat' => ['Snapchat', null],
        'pinterest' => ['Pinterest', 'p:domain_verify'],
        'bing' => ['Bing Webmaster Tools', 'msvalidate.01'],
        'ecommerce' => ['توثيق المتاجر الإلكترونية', null],
        'other' => ['أخرى', null],
    ];

    /** الطريقة => الاسم */
    public const METHODS = [
        'meta' => 'وسم HTML في الصفحة',
        'file' => 'ملف في جذر الموقع',
        'dns' => 'سجل TXT في DNS',
    ];

    protected $fillable = ['establishment_id', 'platform', 'label', 'method', 'name', 'content', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'check_ok' => 'boolean', 'check_result' => 'array', 'history' => 'array'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** اسم المنصة للعرض: المكتوب لـ«أخرى» وإلا اسم المنصة */
    public function platformLabel(): string
    {
        return $this->label ?: __(self::PLATFORMS[$this->platform][0] ?? $this->platform);
    }

    public function methodLabel(): string
    {
        return __(self::METHODS[$this->method] ?? $this->method);
    }

    /** حالة واحدة للعرض: [النص، النبرة] */
    public function state(): array
    {
        return match (true) {
            $this->check_ok === null => [__('لم يُتحقق بعد'), null],
            $this->check_ok => [__('ظاهر'), 'good'],
            default => [__('غير ظاهر'), 'warn'],
        };
    }

    /** قيم نافذة التعديل */
    public function formValues(): array
    {
        $own = fn (string $method, string $value) => $this->method === $method ? $value : '';

        return ['platform' => $this->platform, 'label' => $this->label, 'method' => $this->method,
            'meta_tag' => $own('meta', $this->content), 'meta_name' => $own('meta', $this->name),
            'file_name' => $own('file', $this->name), 'file_content' => $own('file', $this->content),
            'txt_host' => $own('dns', $this->name), 'txt_value' => $own('dns', $this->content)];
    }

    /** يضيف حدثًا إلى سجل التحقق (آخر 20) */
    public function remember(string $action, ?User $user, ?string $note = null): void
    {
        $history = $this->history ?? [];
        array_unshift($history, array_filter(['at' => now()->toIso8601String(), 'action' => $action, 'user' => $user?->name, 'note' => $note], fn ($v) => $v !== null));
        $this->history = array_slice($history, 0, 20);
    }

    /** اسم الحدث في السجل */
    public static function actionLabel(string $action): string
    {
        return __(['created' => 'أُضيف', 'updated' => 'عُدّل', 'checked' => 'تحقق من الظهور'][$action] ?? $action);
    }
}
