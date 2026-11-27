<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تحصيل دفعات العملاء من التطبيق: النقد يدخل عهدة المحصّل، ويتسلّم للصندوق بسند تحويل (custody_transfer_id).
 * صلاحية collect لمدير الفرع والمندوب في الأدوار الموجودة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->foreignId('custody_transfer_id')->nullable()->after('party_id')->constrained('account_transfers')->nullOnDelete());

        DB::table('roles')->get(['id', 'permissions'])->each(function ($r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (in_array('deliver', $p, true) && ! in_array('collect', $p, true)) {
                $p[] = 'collect';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode(array_values($p))]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('custody_transfer_id'));
    }
};
