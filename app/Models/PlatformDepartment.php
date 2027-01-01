<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قسم في فريق المنصة (TAS-3177): خدمة العملاء، والمالية… وله رئيس من أعضائه، وأدوار مقترحة */
class PlatformDepartment extends Model
{
    protected $fillable = ['name', 'description', 'head_id', 'sort'];

    public function members(): HasMany
    {
        return $this->hasMany(PlatformAdmin::class, 'department_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(PlatformRole::class, 'department_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'head_id');
    }
}
