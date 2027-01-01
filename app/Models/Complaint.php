<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** شكوى من بوابة الشكاوى العامة (TAS-3766) */
class Complaint extends Model
{
    /** صفة مقدّم الشكوى */
    public const ROLES = ['customer' => 'عميل متجر', 'merchant' => 'تاجر على المنصة', 'visitor' => 'زائر'];

    /** النوع => [الاسم، الوصف، الأولوية الافتراضية] */
    public const TYPES = [
        'order' => ['طلب أو توصيل', 'تأخر طلب، أو لم يصل، أو وصل ناقصًا أو تالفًا', 'normal'],
        'payment' => ['الدفع والاسترداد', 'خصم مبلغ بلا طلب، أو تأخر استرداد مستحق', 'high'],
        'product' => ['منتج مخالف أو مضلل', 'وصف غير صحيح، أو منتج مقلد أو ممنوع', 'normal'],
        'service' => ['تعامل المتجر', 'سوء تعامل، أو رفض الاستبدال أو الضمان', 'normal'],
        'fraud' => ['احتيال أو انتحال', 'متجر يحتال، أو ينتحل علامة أو جهة', 'urgent'],
        'privacy' => ['البيانات والخصوصية', 'استعمال بياناتك أو رسائل مزعجة', 'high'],
        'platform' => ['نظام لفين', 'الاشتراك والفواتير، أو خلل في النظام', 'normal'],
        'other' => ['أخرى', 'ما لا يندرج تحت ما سبق', 'low'],
    ];

    /** الحالة => [الاسم للمنصة، الاسم لمقدّم الشكوى] */
    public const STATUSES = [
        'new' => ['جديدة', 'استُلمت'],
        'open' => ['قيد المعالجة', 'قيد المعالجة'],
        'waiting' => ['بانتظار مقدّمها', 'بانتظار ردك'],
        'resolved' => ['حُلّت', 'حُلّت'],
        'closed' => ['مغلقة', 'مغلقة'],
    ];

    /** مراحل المتابعة كما يراها مقدّم الشكوى */
    public const STEPS = ['new', 'open', 'resolved'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['code_sent_at' => 'datetime', 'due_at' => 'datetime', 'verified_at' => 'datetime', 'first_response_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'assigned_admin_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ComplaintMessage::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'open', 'waiting'], true);
    }

    /** تجاوزت مهلة الرد وما زالت تنتظر المنصة */
    public function overdue(): bool
    {
        return in_array($this->status, ['new', 'open'], true) && $this->due_at?->isPast();
    }

    /** يقيّم مقدّمها الحل بعد الإغلاق مرة واحدة */
    public function canRate(): bool
    {
        return in_array($this->status, ['resolved', 'closed'], true) && ! $this->rating;
    }

    /** وسيلة التواصل مخفية جزئيًا في الصفحات العامة */
    public function maskedContact(): string
    {
        if ($this->channel === 'email') {
            [$u, $d] = array_pad(explode('@', $this->contact, 2), 2, '');

            return mb_substr($u, 0, 2).'•••@'.$d;
        }

        return substr($this->contact, 0, 3).'•••••'.substr($this->contact, -2);
    }

    public function typeName(): string
    {
        return __(self::TYPES[$this->type][0] ?? 'أخرى');
    }
}
