<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ربط السند بفواتير محددة: المبلغ المخصص يدوياً من سندات القبض/الصرف على الفاتورة (غير «paid» وقت البيع/الشراء
 * اللي يدخل كشف الحساب)، فأعمار الذمم تحسب المفتوح = الإجمالي − المدفوع − المخصص.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'purchases'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal('allocated', 16, 2)->default(0)->after('paid'));
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'purchases'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('allocated'));
        }
    }
};
