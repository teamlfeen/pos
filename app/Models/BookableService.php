<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** خدمة تُحجز بموعد (TAS-2981): مدتها وسعرها، وتُقدَّم حضوريًا أو عن بعد، وما يُدفع مقدمًا (لا شيء، أو عربون، أو كامل السعر) */
class BookableService extends Model
{
    use HasPublicId;

    public const MODES = ['in_person' => 'حضوري', 'remote' => 'عن بعد', 'both' => 'حضوري أو عن بعد'];

    /** مع عضوية النادي الرياضي (TAS-3615): مشمولة للمشتركين (الحصص)، أو تُخصم من جلسات المدرب في العضوية */
    public const GYM_COVER = ['members' => 'مجانية لمشتركي النادي', 'pt' => 'تُخصم من جلسات المدرب في العضوية'];

    /** لمن الخدمة (TAS-3622): حصة للسيدات لا تظهر للرجال في البوابة ولا تُحجز لهم */
    public const GENDERS = ['any' => 'الجميع', 'male' => 'رجال', 'female' => 'نساء'];

    public const PREPAY =['none' => 'الدفع عند الموعد', 'deposit' => 'عربون عند الحجز', 'full' => 'الدفع كاملًا عند الحجز'];

    public const DURATIONS = [10, 15, 20, 30, 45, 60, 75, 90, 120, 180];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'deposit' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(AppointmentProvider::class, 'appointment_provider_service');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function displayDescription(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en ? $this->description_en : $this->description;
    }

    /** @return list<string> الأنواع المتاحة: in_person و/أو remote */
    public function modeList(): array
    {
        return $this->modes === 'both' ? ['in_person', 'remote'] : [$this->modes];
    }

    /** المبلغ المطلوب عند الحجز */
    public function payNow(): float
    {
        return match ($this->prepay) {
            'full' => round((float) $this->price, 2),
            'deposit' => round(min((float) $this->deposit, (float) $this->price ?: (float) $this->deposit), 2),
            default => 0.0,
        };
    }
}
