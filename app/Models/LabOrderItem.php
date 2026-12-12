<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بند في طلب الفحص: تحليل أو فحص أشعة، بباركود عينته وحالته ونتائجه أو تقريره ومرفقاته */
class LabOrderItem extends Model
{
    public const STATUSES = ['ordered' => 'بانتظار العينة', 'collected' => 'سُحبت العينة', 'in_lab' => 'في المختبر', 'ready' => 'النتيجة جاهزة', 'approved' => 'معتمدة', 'cancelled' => 'ملغى'];

    /** ترتيب الحالات لحساب حالة الطلب */
    public const ORDER = ['ordered' => 0, 'collected' => 1, 'in_lab' => 2, 'ready' => 3, 'approved' => 4];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'attachments' => 'array', 'collected_at' => 'datetime', 'received_at' => 'datetime', 'resulted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LabTest::class, 'lab_test_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(LabResult::class)->orderBy('sort')->orderBy('id');
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function isRadiology(): bool
    {
        return $this->kind === 'radiology';
    }
}
