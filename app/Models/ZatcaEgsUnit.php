<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** وحدة توليد الفواتير الإلكترونية (EGS) لفرع واحد */
class ZatcaEgsUnit extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'not_onboarded' => 'غير مسجّل', 'compliance_pending' => 'بانتظار فحوصات الامتثال', 'compliance_ready' => 'جاهز للتفعيل',
        'active' => 'مفعّل', 'suspended' => 'موقوف (خطأ صلاحية)', 'expired' => 'الشهادة منتهية', 'deactivated' => 'معطّل',
    ];

    public const ENVIRONMENTS = ['sandbox' => 'بيئة المطورين', 'simulation' => 'المحاكاة', 'production' => 'الإنتاج'];

    /** البيئات المتاحة للتسجيل: خادم الإنتاج يسجّل على بيئة الهيئة الفعلية فقط، وبيئات التجربة للنسخ المحلية والاختبار */
    public static function environments(): array
    {
        return app()->isProduction() ? ['production' => self::ENVIRONMENTS['production']] : self::ENVIRONMENTS;
    }

    /** القيمة الابتدائية لـ PIH: base64(hex(sha256("0"))) */
    public const GENESIS_PIH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    protected $guarded = ['id'];

    protected $hidden = ['private_key', 'compliance_token', 'compliance_secret', 'production_token', 'production_secret'];

    protected function casts(): array
    {
        return [
            'private_key' => 'encrypted', 'compliance_token' => 'encrypted', 'compliance_secret' => 'encrypted',
            'production_token' => 'encrypted', 'production_secret' => 'encrypted',
            'certificate_expires_at' => 'datetime', 'activated_at' => 'datetime', 'last_error' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $u) => $u->uuid ??= (string) Str::uuid());
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** يوقّع فواتير جديدة؟ (المعطّل يبلّغ المعلّق فقط) */
    public function canSign(): bool
    {
        return $this->status === 'active' && $this->production_token;
    }

    /** الشهادة الحالية (base64 DER) والسر لترويسة Basic */
    public function credentials(): array
    {
        return $this->production_token
            ? [$this->production_token, $this->production_secret]
            : [$this->compliance_token, $this->compliance_secret];
    }
}
