<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تقرير مخصص (TAS-3128): مصدر من App\Reports\Custom\Sources وأعمدة وتجميع وفلاتر ثابتة، يُعرض ويُصدَّر ويُرسل بالبريد مثل الأساسية */
class ReportDefinition extends Model
{
    use HasPublicId;

    public const SCHEDULES = ['daily' => 'يوميًا (بيانات أمس)', 'weekly' => 'أسبوعيًا، الأحد (آخر 7 أيام)', 'monthly' => 'شهريًا، أول الشهر (الشهر الماضي)'];

    public const CHARTS = ['bar' => 'أعمدة', 'line' => 'خطي', 'pie' => 'دائري'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['config' => 'array', 'emails' => 'array', 'last_sent_on' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** يراه: صاحبه دائمًا، وغيره إن كان مشتركًا وعنده صلاحية مصدره */
    public function visibleTo(User $user): bool
    {
        $src = \App\Reports\Custom\Sources::get($this->source);

        return $this->establishment_id === $user->establishment_id && $src && $user->can('reports') && $user->can($src['permission'])
            && ($this->visibility === 'all' || $this->user_id === $user->id);
    }

    /** يعدّله ويحذفه: صاحبه، أو من له صلاحية الإعدادات */
    public function editableBy(User $user): bool
    {
        return $this->visibleTo($user) && ($this->user_id === $user->id || $user->can('settings'));
    }
}
