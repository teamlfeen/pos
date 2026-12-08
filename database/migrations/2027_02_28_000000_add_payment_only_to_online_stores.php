<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الدفع الإلكتروني قسم مستقل في الإعدادات (TAS-3233): المنشأة بلا متجر إلكتروني يُنشأ لها «حساب دفع» داخلي
 * (سجل متجر مغلق لا يظهر في قوائم المتاجر) يحمل إعداد البوابات والمحفظة، ويصير متجرها الأول إن أنشأت متجرًا لاحقًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->boolean('payment_only')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn('payment_only');
        });
    }
};
