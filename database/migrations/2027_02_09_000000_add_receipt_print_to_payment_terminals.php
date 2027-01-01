<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// إيصال الشبكة (TAS-3113): terminal = يطبعه جهاز الشبكة، pos = يُطبع بعد الفاتورة الحرارية بشكل إيصال الشبكة (نسختا العميل والتاجر)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_terminals', function (Blueprint $table) {
            $table->string('receipt_print', 10)->default('terminal')->after('integration');
        });
    }

    public function down(): void
    {
        Schema::table('payment_terminals', function (Blueprint $table) {
            $table->dropColumn('receipt_print');
        });
    }
};
