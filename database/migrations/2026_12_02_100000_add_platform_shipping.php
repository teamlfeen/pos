<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * شحن سبيل عبر حساب طرود للمنصة (TAS-2858): شركة الشحن التي اختارها العميل في إتمام الطلب (رقمها لدى طرود واسمها)،
 * وتكلفة الشحنات المخصومة من محفظة مدفوعات المتجر في التسوية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('courier_id', 20)->nullable()->after('carrier_service');
        });
        Schema::table('store_payouts', function (Blueprint $table) {
            $table->decimal('shipping', 12, 2)->default(0)->after('fees');
        });
    }

    public function down(): void
    {
        Schema::table('store_payouts', fn (Blueprint $table) => $table->dropColumn('shipping'));
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn('courier_id'));
    }
};
