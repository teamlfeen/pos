<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductRecall extends Model
{
    use HasPublicId;

    public const REASONS = ['defect' => 'عيب مصنعي', 'safety' => 'خطر على السلامة', 'quality' => 'جودة غير مطابقة', 'labeling' => 'خطأ في الملصق/البيانات', 'other' => 'سبب آخر'];

    public const ACTIONS = ['refund' => 'استرجاع المبلغ', 'replace' => 'استبدال بقطعة سليمة', 'repair' => 'إصلاح مجاني', 'inspect' => 'فحص القطعة'];

    public const CONTACT_STATUSES = [
        'pending' => ['لم يُتواصل', 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300'],
        'contacted' => ['تم التواصل', 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300'],
        'returned' => ['أرجع القطعة', 'bg-violet-50 text-violet-700 dark:bg-violet-950 dark:text-violet-300'],
        'resolved' => ['تمت المعالجة', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'],
        'unreachable' => ['تعذّر الوصول', 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['batches' => 'array', 'serials' => 'array', 'sold_from' => 'date', 'sold_to' => 'date', 'block_sales' => 'boolean', 'closed_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(WarrantyAgent::class, 'warranty_agent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ProductRecallContact::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** نطاق الاستدعاء بكلام مختصر */
    public function scopeLine(): string
    {
        return collect([
            $this->batches ? __('الدفعات: :list', ['list' => implode('، ', $this->batches)]) : null,
            $this->serials ? __(':count رقم تسلسلي', ['count' => count($this->serials)]) : null,
            $this->sold_from || $this->sold_to ? __('المبيع').' '.($this->sold_from ? __('من :date', ['date' => $this->sold_from->format('Y-m-d')]) : '').($this->sold_to ? ' '.__('إلى :date', ['date' => $this->sold_to->format('Y-m-d')]) : '') : null,
        ])->filter()->join(' · ') ?: __('كل القطع المباعة');
    }
}
