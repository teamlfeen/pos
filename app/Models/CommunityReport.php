<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بلاغ عن موضوع أو رد في المجتمع (TAS-3768): open ← dismissed (لا مخالفة) أو removed (حُذف المحتوى) */
class CommunityReport extends Model
{
    public const REASONS = [
        'spam' => 'إعلان أو رسائل مزعجة',
        'abuse' => 'إساءة أو ألفاظ غير لائقة',
        'personal' => 'بيانات شخصية أو معلومات حساسة',
        'off_topic' => 'خارج موضوع المجتمع',
        'other' => 'سبب آخر',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(CommunityTopic::class, 'community_topic_id');
    }

    public function reply(): BelongsTo
    {
        return $this->belongsTo(CommunityReply::class, 'community_reply_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
