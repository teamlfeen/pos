<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** رسالة صادرة (بالطابور، مع حالتها وأخطائها) أو واردة من IMAP، مربوطة بالطرف والمستند والسلسلة */
class MailMessage extends Model
{
    use HasPublicId;

    public const KINDS = [
        'invoice' => 'فاتورة',
        'quotation' => 'عرض سعر',
        'purchase_order' => 'أمر شراء',
        'statement' => 'كشف حساب',
        'digital' => 'مشتريات رقمية',
        'reply' => 'رد',
        'test' => 'رسالة تجربة',
        'other' => 'رسالة',
    ];

    public const STATUSES = ['queued' => 'في الطابور', 'sent' => 'أُرسلت', 'failed' => 'تعذّر الإرسال', 'received' => 'واردة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'cc' => 'array',
            'attachments' => 'array',
            'automatic' => 'boolean',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOut(): bool
    {
        return $this->direction === 'out';
    }

    /** رابط المستند المربوط ورقمه للعرض */
    public function documentLink(): ?array
    {
        $s = $this->document;

        return match (true) {
            $s instanceof Invoice => [route('invoices.show', $s), $s->number],
            $s instanceof Quotation => [route('quotations.show', $s), $s->displayNumber()],
            $s instanceof PurchaseOrder => [route('purchase-orders.show', $s), $s->number],
            default => null,
        };
    }
}
