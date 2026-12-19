<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل كل استدعاء أداة من المساعد الذكي (TAS-2967): الأداة وقسمها ونتيجتها ومدخلاتها بعد الحجب */
class McpCall extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public const OUTCOMES = ['ok' => 'نُفّذ', 'error' => 'خطأ', 'denied' => 'مرفوض: بلا صلاحية', 'locked' => 'مرفوض: بيانات مقفلة', 'paused' => 'مرفوض: المساعد موقوف'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['args' => 'array', 'writes' => 'boolean', 'created_at' => 'datetime'];
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }

    /** يُحفظ السجل 180 يومًا */
    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(180));
    }

    /** المدخلات مختصرة: النصوص الطويلة تُقص، والكل في حدود 4 كيلوبايت */
    public static function clip(array $args): ?array
    {
        if (! $args) {
            return null;
        }
        array_walk_recursive($args, function (&$v) {
            if (is_string($v) && mb_strlen($v) > 200) {
                $v = mb_substr($v, 0, 200).'…';
            }
        });
        $json = json_encode($args, JSON_UNESCAPED_UNICODE);

        return strlen($json) > 4096 ? ['_' => mb_strcut($json, 0, 4000).'…'] : $args;
    }
}
