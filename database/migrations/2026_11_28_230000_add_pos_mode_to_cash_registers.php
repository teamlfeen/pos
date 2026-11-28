<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// وضع شاشة البيع إعداد للصندوق: keys (لوحة مفاتيح وماسح) أو touch (شاشة لمس)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->string('pos_mode', 10)->default('keys')->after('printer_type');
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropColumn('pos_mode');
        });
    }
};
