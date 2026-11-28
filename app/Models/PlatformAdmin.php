<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** مشرف المنصة: يدير المتاجر والباقات والاشتراكات (حارس platform، منفصل عن مستخدمي المتاجر) */
class PlatformAdmin extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
