<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سياسة تعديل الطلب لكل متجر (طلب حسن 01/12): ما يستطيعه العميل في صفحة طلبه قبل التجهيز —
 * إلغاء بعض المنتجات، وإلغاء الطلب كله، وإضافة ملاحظة تصل التاجر (online_orders.customer_notes: [{text, at}])
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->boolean('customer_cancel_items')->default(true)->after('require_login');
            $table->boolean('customer_cancel_order')->default(true)->after('customer_cancel_items');
            $table->boolean('customer_notes')->default(true)->after('customer_cancel_order');
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->json('customer_notes')->nullable()->after('removed_items');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn('customer_notes');
        });
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn(['customer_cancel_items', 'customer_cancel_order', 'customer_notes']);
        });
    }
};
