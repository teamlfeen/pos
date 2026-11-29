<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Department extends Model
{
    /** نوع القسم: يحدد طبيعة عمله (البيع من معرض، الخدمة، التجهيز، المخزن، الإدارة) */
    public const TYPES = [
        'sales' => 'مبيعات',
        'service' => 'خدمات',
        'production' => 'إنتاج وتجهيز',
        'warehouse' => 'مخازن',
        'admin' => 'إداري',
        'support' => 'دعم وصيانة',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** حساب الدخول لمدير القسم (يُضبط من موظف المدير إن كان له حساب) */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** فريق القسم: المدير والأعضاء (الموظف في أكثر من قسم) */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'department_members')->withPivot('role')->withTimestamps();
    }

    public function managerEmployee(): ?Employee
    {
        return $this->members->first(fn ($e) => $e->pivot->role === 'manager');
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /**
     * يحفظ الفريق: المدير (اختياري) والأعضاء. المدير عضو بدور «مدير»، وحساب دخوله في manager_id.
     *
     * @param  array<int>  $memberIds
     */
    public function syncTeam(?int $managerId, array $memberIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $memberIds)));
        $rows = array_fill_keys(array_diff($ids, [$managerId]), ['role' => 'member']);
        if ($managerId) {
            $rows[$managerId] = ['role' => 'manager'];
        }
        $this->members()->sync($rows);
        $this->update(['manager_id' => $managerId ? Employee::whereKey($managerId)->value('user_id') : null]);
    }
}
