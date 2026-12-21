<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * محادثة (TAS-2916): بين التاجر وعميله (customer)، أو تذكرة دعم بين التاجر والمنصة (support).
 * merchant_unread = ما لم يقرأه التاجر، وother_unread = ما لم يقرأه الطرف الآخر (العميل أو المنصة).
 * access_token رابط العميل للمحادثة دون دخول (مثل رابط تتبع الطلب).
 */
class Conversation extends Model
{
    use HasPublicId;

    public const STATUSES = ['open' => 'مفتوحة', 'closed' => 'مغلقة'];

    /** تصنيفات تذاكر الدعم */
    public const CATEGORIES = [
        'technical' => 'مشكلة تقنية',
        'billing' => 'الاشتراك والفواتير',
        'payments' => 'المدفوعات والتسويات',
        'store' => 'المتجر الإلكتروني',
        'zatca' => 'الفوترة الإلكترونية (زاتكا)',
        'account' => 'الحساب والتوثيق',
        'feature' => 'اقتراح ميزة',
        'other' => 'أخرى',
    ];

    public const PRIORITIES = ['low' => 'منخفضة', 'normal' => 'عادية', 'high' => 'عالية', 'urgent' => 'عاجلة'];

    /** نوع محادثة الدعم (TAS-3767): تذكرة بموضوع وتصنيف ومهلة، أو محادثة فورية من صندوق الدعم */
    public const KINDS = ['ticket' => 'تذكرة', 'chat' => 'محادثة'];

    /** مهلة الرد الافتراضية على التذكرة بالساعات حسب الأولوية، ويعدّلها فريق المنصة لكل تذكرة */
    public const SLA_HOURS = ['urgent' => 4, 'high' => 8, 'normal' => 24, 'low' => 72];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'closed_at' => 'datetime', 'due_at' => 'datetime'];
    }

    public function isChat(): bool
    {
        return $this->kind === 'chat';
    }

    /** تجاوزت التذكرة مهلتها وهي ما زالت بانتظار رد المنصة */
    public function overdue(): bool
    {
        return $this->isOpen() && $this->due_at && $this->due_at->isPast() && $this->last_sender === 'merchant';
    }

    public static function dueFor(string $priority): \Illuminate\Support\Carbon
    {
        return now()->addHours(self::SLA_HOURS[$priority] ?? 24);
    }

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->access_token ??= Str::random(40);
            $c->last_message_at ??= now();
        });
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** مسؤول التذكرة من فريق المنصة (TAS-3177) */
    public function platformAssignee(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'assigned_admin_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)->latestOfMany();
    }

    public function isSupport(): bool
    {
        return $this->channel === 'support';
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** بانتظار رد التاجر: آخر رسالة من العميل أو المنصة والمحادثة مفتوحة */
    public function awaitsMerchant(): bool
    {
        return $this->isOpen() && in_array($this->last_sender, ['customer', 'platform'], true);
    }

    /** اسم الطرف الآخر كما يراه التاجر */
    public function counterpart(): string
    {
        return $this->isSupport() ? __('دعم المنصة') : ($this->party?->name ?? $this->order?->customer_name ?? __('عميل'));
    }

    /** المستند المرتبط: [رابط عند التاجر، الرقم] */
    public function documentLink(): ?array
    {
        if ($this->order) {
            return [route('online-orders.show', $this->order), '#'.$this->order->number];
        }
        if ($this->invoice) {
            return [route('invoices.show', $this->invoice), $this->invoice->number];
        }

        return null;
    }
}
