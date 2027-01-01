<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ربط طرود (TAS-2845): إعدادات الشركة غير السرية (طريقة اختيار شركة الشحن، ونوع الشحنة، وعناوين الاستلام المسجّلة لكل فرع)،
 * وعلى الطلب: رقم طلبه لدى المزود، وشركة الشحن المختارة عبره، وتكلفتها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipping_carriers', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('credentials');
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('carrier_ref', 40)->nullable()->after('awb');
            $table->string('carrier_service', 80)->nullable()->after('carrier_ref');
            $table->decimal('shipping_cost', 10, 2)->nullable()->after('carrier_service');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn(['carrier_ref', 'carrier_service', 'shipping_cost']));
        Schema::table('shipping_carriers', fn (Blueprint $table) => $table->dropColumn('settings'));
    }
};
