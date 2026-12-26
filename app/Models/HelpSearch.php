<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** كلمة بحث في مركز المساعدة (TAS-3748): عدد مرات البحث بها، وكم مرة لم تجد نتيجة، فتعرف المنصة ما ينقص المحتوى */
class HelpSearch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_at' => 'datetime'];
    }
}
