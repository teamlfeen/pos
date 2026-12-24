<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب شراء داخلي: احتياج فرع/موظف يعتمده مسؤول المشتريات ثم يتحول لأمر شراء */
class PurchaseRequest extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمد', 'ordered' => 'تم الطلب من المورد', 'transfer' => 'طُلب من فرع', 'received' => 'وصل', 'delivered' => 'سُلّم للعميل', 'rejected' => 'مرفوض', 'cancelled' => 'ملغي'];

    public const TONES = ['pending' => 'badge-warn', 'approved' => 'badge-good', 'ordered' => '', 'transfer' => '', 'received' => 'badge-good', 'delivered' => '', 'rejected' => 'badge-bad', 'cancelled' => ''];

    /** سبب الطلب (TAS-3661): تغذية المستودع، أو طلب عميل من نقطة البيع يُبلَّغ عند الوصول */
    public const REASONS = ['restock' => 'تغذية المستودع', 'customer' => 'طلب عميل'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['needed_by' => 'date', 'reviewed_at' => 'datetime', 'arrived_at' => 'datetime', 'customer_notified_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function forCustomer(): bool
    {
        return $this->reason === 'customer';
    }

    /** فاتورة الاستلام في نقطة البيع */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function transferRequest(): BelongsTo
    {
        return $this->belongsTo(TransferRequest::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(CustomerDeposit::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class)->orderBy('sort');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
