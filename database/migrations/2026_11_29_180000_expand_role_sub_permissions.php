<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** الصلاحيات الفرعية لكل قسم: كل دور عنده القسم يأخذ فرعياته الافتراضية فلا يتغير عليه شيء */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->orderBy('id')->each(function ($r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            $x = Role::expand($p);
            if (count($x) !== count($p)) {
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode($x)]);
            }
        });
    }

    public function down(): void {}
};
