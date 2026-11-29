<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** بيانات التوصيل للطلب: {name, phone, address} — تظهر على تذكرة المطبخ والحساب والفاتورة */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->json('delivery')->nullable()->after('party_id');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropColumn('delivery');
        });
    }
};
