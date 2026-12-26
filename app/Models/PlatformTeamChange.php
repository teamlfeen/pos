<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل تغييرات فريق المنصة (TAS-3177): من غيّر ماذا في المستخدمين والأدوار والأقسام */
class PlatformTeamChange extends Model
{
    public const UPDATED_AT = null;

    public const SUBJECTS = ['admin' => 'مستخدم', 'role' => 'دور', 'department' => 'قسم'];

    public const ACTIONS = [
        'created' => 'إضافة', 'updated' => 'تعديل', 'deleted' => 'حذف',
        'disabled' => 'إيقاف', 'enabled' => 'تفعيل', 'invited' => 'إرسال دعوة', 'joined' => 'قبول الدعوة',
    ];

    /** أسماء الحقول في التفصيل */
    public const FIELDS = [
        'name' => 'الاسم', 'email' => 'البريد', 'phone' => 'الجوال', 'job_title' => 'المسمى الوظيفي', 'department' => 'القسم', 'role' => 'الدور',
        'description' => 'الوصف', 'head' => 'رئيس القسم', 'permissions' => 'الصلاحيات', 'full_access' => 'الصلاحيات الكاملة',
    ];

    protected $fillable = ['actor_id', 'subject_type', 'subject_id', 'subject_name', 'action', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'actor_id');
    }

    public static function record(?PlatformAdmin $actor, string $type, Model $subject, string $action, array $details = []): self
    {
        return self::create([
            'actor_id' => $actor?->id, 'subject_type' => $type, 'subject_id' => $subject->getKey(),
            'subject_name' => (string) $subject->getAttribute('name'), 'action' => $action, 'details' => $details ?: null,
        ]);
    }
}
