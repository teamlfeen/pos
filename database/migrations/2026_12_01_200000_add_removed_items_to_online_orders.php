<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المنتجات التي ألغاها العميل من طلبه قبل التجهيز (TAS-2783): الاسم والكمية والمبلغ والوقت، لسجل الطلب عند العميل والتاجر */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->json('removed_items')->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn('removed_items');
        });
    }
};
