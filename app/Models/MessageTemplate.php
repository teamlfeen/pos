<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/** رد جاهز للمراسلة: نص فيه {name} و{order} و{store} يُستبدل عند الإدراج */
class MessageTemplate extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];
}
