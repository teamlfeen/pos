<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * بند يُضاف إلى الفاتورة القادمة (TAS-3498): فرق السعر لما أُضيف أثناء الفترة المدفوعة (صندوق، أو مستخدمون، أو فرع، أو خدمة)
 * بنسبة المدة المتبقية منها. يُلغى إن أُزيل ما أُضيف قبل الفاتورة، ويُربط بالدفعة التي حصّلته.
 */
class SubscriptionCharge extends Model
{
    protected $guarded = ['id'];

    public const CHOICES = [
        'branches' => '{1} فرع إضافي|{2} فرعان إضافيان|[3,10] :count فروع إضافية|[11,*] :count فرعًا إضافيًا',
        'registers' => '{1} صندوق إضافي|{2} صندوقان إضافيان|[3,10] :count صناديق إضافية|[11,*] :count صندوقًا إضافيًا',
        'users' => '{1} مستخدم إضافي|{2} مستخدمان إضافيان|[3,10] :count مستخدمين إضافيين|[11,*] :count مستخدمًا إضافيًا',
    ];

    protected function casts(): array
    {
        return [
            'added' => 'array',
            'state' => 'array',
            'before_total' => 'decimal:2',
            'after_total' => 'decimal:2',
            'fraction' => 'float',
            'amount' => 'decimal:2',
            'period_to' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function scopePending($q)
    {
        return $q->whereNull('voided_at')->whereNull('subscription_payment_id');
    }

    /** وصف التغيير بلغة الصفحة: «صندوق إضافي»، «+5 مستخدمين»، «فرع إضافي»، أو اسم الخدمة المضافة */
    public function describe(): string
    {
        $c = $this->added ?? [];
        $parts = [];
        foreach ($c['services'] ?? [] as $key) {
            $parts[] = __('خدمة «:name»', ['name' => CoreService::query()->where('key', $key)->first()?->label() ?? $key]);
        }
        foreach (self::CHOICES as $k => $text) {
            if (($n = (int) ($c[$k] ?? 0)) > 0) {
                $parts[] = trans_choice($text, $n, ['count' => $n]);
            }
        }

        return implode(app()->getLocale() === 'ar' ? '، ' : ', ', $parts) ?: __('تعديل الاشتراك');
    }
}
