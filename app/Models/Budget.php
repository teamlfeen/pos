<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** موازنة تقديرية سنوية لمراكز التكلفة (أقسام أو فروع) */
class Budget extends Model
{
    use HasPublicId;

    public const SCOPES = ['department' => 'الأقسام', 'branch' => 'الفروع'];

    public const STATUSES = ['draft' => 'مسودة', 'approved' => 'معتمدة'];

    /** طريقة تعبئة الموازنة الجديدة */
    public const METHODS = ['blank' => 'فارغة (أملؤها بنفسي)', 'last_year' => 'فعلي نفس الشهر من السنة السابقة', 'average' => 'متوسط آخر 3 أشهر فعلية لكل شهر'];

    public const MONTHS = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function dim(): string
    {
        return $this->scope.'_id';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function statusBadge(): string
    {
        return $this->isApproved() ? 'badge-good' : 'badge-warn';
    }
}
