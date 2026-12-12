<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رسالة في محادثة: sender = customer | merchant | platform | system، والمرفقات [{path, name, mime, size}] على القرص الخاص */
class ConversationMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attachments' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }

    public function isImage(int $n): bool
    {
        return str_starts_with((string) ($this->attachments[$n]['mime'] ?? ''), 'image/');
    }
}
