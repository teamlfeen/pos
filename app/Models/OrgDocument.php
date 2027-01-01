<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** وثيقة المنشأة أو الفرع: الرقم وجهة الإصدار والتواريخ والمرفقات، والتجديد يحفظ النسخة السابقة في السجل */
class OrgDocument extends Model
{
    use HasPublicId;

    /** وثائق المنشأة الشائعة في السعودية */
    public const ESTABLISHMENT_TYPES = [
        'cr' => 'السجل التجاري',
        'vat' => 'شهادة التسجيل في ضريبة القيمة المضافة',
        'zakat' => 'شهادة الزكاة',
        'national_address' => 'شهادة العنوان الوطني',
        'chamber' => 'عضوية الغرفة التجارية',
        'gosi' => 'شهادة التأمينات الاجتماعية',
        'nitaqat' => 'شهادة السعودة (نطاقات)',
        'baladi' => 'شهادة منصة بلدي',
    ];

    /** وثائق الفرع (المحل) */
    public const BRANCH_TYPES = [
        'municipal' => 'رخصة البلدية',
        'civil_defense' => 'ترخيص الدفاع المدني',
        'signboard' => 'رخصة اللوحة',
        'food_safety' => 'ترخيص هيئة الغذاء والدواء',
        'lease' => 'عقد الإيجار',
        'insurance' => 'وثيقة تأمين المحل',
    ];

    public const OTHER = 'other';

    /** الأيام قبل الانتهاء التي تبدأ فيها الوثيقة «تنتهي قريبًا» افتراضيًا */
    public const ALERT_DAYS = [15, 30, 60, 90];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => DateOnly::class, 'expires_on' => DateOnly::class, 'archived_at' => 'datetime', 'alert_days' => 'integer'];
    }

    public static function types(): array
    {
        return self::ESTABLISHMENT_TYPES + self::BRANCH_TYPES + [self::OTHER => 'وثيقة أخرى'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(OrgDocumentFile::class);
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** السارية (غير المؤرشفة بالتجديد) */
    public function scopeCurrent(Builder $q): Builder
    {
        return $q->whereNull('archived_at');
    }

    public function label(): string
    {
        return $this->type === self::OTHER ? ($this->title ?: __('وثيقة أخرى')) : __(self::types()[$this->type] ?? $this->type);
    }

    public function owner(): string
    {
        return $this->branch?->name ?? __('المنشأة');
    }

    /** الأيام المتبقية على الانتهاء (سالب = منتهية)، أو null بلا تاريخ انتهاء */
    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) now(config('app.display_timezone'))->startOfDay()->diffInDays($this->expires_on, false) : null;
    }

    /** الحالة: [key (expired|soon|valid|open), tone (bad|warn|good|null), نص] */
    public function state(): array
    {
        $left = $this->daysLeft();

        return match (true) {
            $left === null => ['open', null, __('بلا تاريخ انتهاء')],
            $left < 0 => ['expired', 'bad', trans_choice('{1} منتهية منذ يوم|{2} منتهية منذ يومين|[3,10] منتهية منذ :count أيام|[11,*] منتهية منذ :count يومًا', -$left)],
            $left === 0 => ['soon', 'bad', __('تنتهي اليوم')],
            $left <= $this->alert_days => ['soon', 'warn', trans_choice('{1} تنتهي بعد يوم|{2} تنتهي بعد يومين|[3,10] تنتهي بعد :count أيام|[11,*] تنتهي بعد :count يومًا', $left)],
            default => ['valid', 'good', trans_choice('{1} سارية · يوم واحد|{2} سارية · يومان|[3,10] سارية · :count أيام|[11,*] سارية · :count يومًا', $left)],
        };
    }

    /** سجل النسخ السابقة (الأحدث أولًا) */
    public function history(): array
    {
        $out = [];
        $doc = $this->predecessor;
        while ($doc && count($out) < 20) {
            $out[] = $doc;
            $doc = $doc->predecessor;
        }

        return $out;
    }
}
