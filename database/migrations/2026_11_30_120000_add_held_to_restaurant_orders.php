<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** طلب نوعه «الدفع قبل التحضير» (حسب إعدادات المطعم) يُحفظ ولا يصل المطبخ حتى يُدفع */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->boolean('held')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropColumn('held');
        });
    }
};
