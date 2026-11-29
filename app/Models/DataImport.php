<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataImport extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const TYPES = ['products' => 'الأصناف', 'customers' => 'العملاء', 'suppliers' => 'الموردين', 'employees' => 'الموظفين'];

    /** الصلاحية المطلوبة لكل نوع */
    public const PERMISSIONS = ['products' => 'stock', 'customers' => 'sell', 'suppliers' => 'purchase', 'employees' => 'hr-employees-manage'];

    public const MODES = ['create' => 'إضافة الجديد فقط (الموجود يتجاهل)', 'upsert' => 'إضافة الجديد وتحديث الموجود'];

    protected function casts(): array
    {
        return ['options' => 'array', 'headers' => 'array', 'rows' => 'array', 'results' => 'array', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mapping(): array
    {
        return $this->options['mapping'] ?? [];
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }
}
