<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// موضع تصنيفات نقطة بيع المطعم لكل صندوق (TAS-3112): side = عمود جانبي (الحالي)، top = صف أفقي فوق الأصناف
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->string('cat_layout', 8)->default('side')->after('pos_mode');
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropColumn('cat_layout');
        });
    }
};
