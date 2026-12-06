<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** طلب خدمة من التاجر (TAS-3147): يُملأ ثم يُدفع، ثم ينفذه فريق المنصة أو يرفضه مع الاسترداد */
class ServiceOrder extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'awaiting_payment' => ['بانتظار الدفع', 'badge-warn'],
        'new' => ['جديد', 'badge-warn'],
        'in_progress' => ['قيد التنفيذ', 'badge'],
        'done' => ['منفّذ', 'badge-good'],
        'rejected' => ['مرفوض', 'badge-bad'],
        'cancelled' => ['ملغى', 'badge'],
    ];

    public const REFUNDS = ['refunded' => 'استُرد المبلغ', 'pending' => 'الاسترداد قيد التنفيذ', 'manual' => 'يُسترد يدويًا'];

    /** حقول نموذج الطلب: [المفتاح => [التسمية، إجباري؟، الحد الأقصى]] */
    public const BRIEF = [
        'headline' => ['عنوان الإعلان أو الرسالة', true, 120],
        'offer' => ['ما تريد ترويجه (منتج، عرض، المتجر كله)', true, 500],
        'link' => ['رابط الوجهة', false, 300],
        'city' => ['المدينة أو المنطقة المستهدفة', false, 100],
        'start_on' => ['تاريخ البدء المفضل', false, 10],
        'notes' => ['ملاحظات للفريق', false, 1000],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['brief' => 'array', 'price' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'quantity' => 'integer',
            'paid_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(PlatformService::class, 'platform_service_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    /** آخر دفعة ناجحة للطلب */
    public function payment(): HasOne
    {
        return $this->hasOne(OnlinePayment::class)->where('status', 'paid')->latestOfMany();
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }

    public function title(): string
    {
        return ($this->service?->label() ?? '').' — '.($this->package?->label() ?? $this->package_name);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(PlatformServicePackage::class, 'platform_service_package_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'in_progress'], true);
    }
}
