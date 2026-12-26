<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تعديل أجراه مساعد ذكي: قبل وبعد، ويُعتمد أو يُرفض أو يُتراجع عنه (TAS-2839) */
class McpChange extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const STATUSES = ['applied' => 'منشور', 'pending' => 'بانتظار موافقتك', 'undone' => 'تُراجع عنه', 'rejected' => 'مرفوض'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'decided_at' => 'datetime'];
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }
}
