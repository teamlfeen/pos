<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صندوق القناة (TAS-3923): صندوق داخلي لكل فرع بلا محل، تصدر عليه فواتير طلبات المتجر الإلكتروني والمنيو بلا وردية،
 * ولا يظهر للتاجر في الصناديق ولا نقطة البيع ولا الورديات (نطاق CashRegister العام).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->boolean('is_channel')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->dropColumn('is_channel');
        });
    }
};
