<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بطاقة الموظف في المحفظة (TAS-3938): تُشعره بالطلبات الجديدة. state عدد ما ينتظره آخر مرة وصلت الأجهزة، وnotice آخر إشعار («#12 — المنيو»)
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('notice', 160)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn('notice');
        });
    }
};
