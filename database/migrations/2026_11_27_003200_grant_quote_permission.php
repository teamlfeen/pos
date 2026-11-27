<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // الأدوار الموجودة اللي تبيع تاخذ صلاحية عروض الأسعار (الأدوار الجديدة من Role::DEFAULTS)
    public function up(): void
    {
        DB::table('roles')->get(['id', 'permissions'])->each(function ($r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (in_array('sell', $p, true) && ! in_array('quote', $p, true)) {
                $p[] = 'quote';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode(array_values($p))]);
            }
        });
    }

    public function down(): void {}
};
