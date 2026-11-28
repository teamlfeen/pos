<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// الطباعة الفورية: بعد إصدار الفاتورة تُرسل للطابعة مباشرة من نقطة البيع (بدل فتح تبويب معاينة)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->boolean('auto_print')->default(false)->after('printer_type');
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', fn (Blueprint $table) => $table->dropColumn('auto_print'));
    }
};
