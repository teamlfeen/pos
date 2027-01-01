<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب فحص (TAS-2982): مريض وجهة طلب، وبنود (تحاليل وأشعة) لكل منها عينة وحالة ونتيجة، ثم الاعتماد والتسليم برابط آمن */
class LabOrder extends Model
{
    use HasPublicId;

    /** الحالة تُشتق من أبطأ بند: الطلب لا يُعتمد حتى تُعتمد كل بنوده */
    public const STATUSES = [
        'ordered' => 'بانتظار العينة', 'collected' => 'سُحبت العينة', 'in_lab' => 'في المختبر', 'ready' => 'النتيجة جاهزة',
        'approved' => 'معتمدة', 'delivered' => 'سُلّمت', 'cancelled' => 'ملغى',
    ];

    public const SOURCES = ['walk_in' => 'مباشرة', 'doctor' => 'بطلب طبيب'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['patient_birth_date' => 'date', 'total' => 'decimal:2', 'panels' => 'array', 'approved_at' => 'datetime', 'delivered_at' => 'datetime', 'viewed_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoiceRequest(): BelongsTo
    {
        return $this->belongsTo(InvoiceRequest::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(LabOrderItem::class)->orderBy('id');
    }

    /** العمر بالسنوات وقت الطلب (للقيم المرجعية) */
    public function ageYears(): ?int
    {
        return $this->patient_birth_date ? (int) $this->patient_birth_date->diffInYears($this->created_at ?? now()) : null;
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['delivered', 'cancelled'], true);
    }
}
