<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تقييم زائر لمقالة (TAS-3748): مفيدة أم لا، وسبب «لا» وتعليقه. الزائر بصمة مجهولة الهوية، وتقييم واحد له لكل مقالة */
class HelpFeedback extends Model
{
    protected $table = 'help_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(HelpArticle::class, 'help_article_id');
    }
}
