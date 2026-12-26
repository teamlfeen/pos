<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** عميل OAuth سجّل نفسه تلقائيًا (Claude وChatGPT…) — عميل عام بلا سر، والتحقق بـ PKCE (TAS-2839) */
class McpClient extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array'];
    }
}
