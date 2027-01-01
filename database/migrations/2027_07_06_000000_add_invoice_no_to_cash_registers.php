<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * رقم الصندوق في فرعه (1، 2…) داخل رقم الفاتورة التي تصدر دون اتصال (BUG-5335، طلب حسن 01/01):
 * ‎INV-<الفرع>-<رقم الصندوق>-000001 أرقامًا فقط. يُسجَّل مرة واحدة ولا يُعاد لصندوق آخر ولو حُذف، فلا تتضارب الأرقام.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->unsignedSmallInteger('invoice_no')->nullable()->after('code');
            $table->unique(['branch_id', 'invoice_no']);
        });
        // الأرقام المحجوزة بالشكل السابق (R<معرّف الصندوق>) ولم تُستخدم: يأخذ الجهاز بدلها أرقامًا بالشكل الجديد
        DB::table('offline_invoice_numbers')->whereNull('invoice_id')->delete();
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'invoice_no']);
            $table->dropColumn('invoice_no');
        });
    }
};
