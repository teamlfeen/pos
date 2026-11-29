<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** طلب المتجر الإلكتروني (أو تطبيقات التوصيل) في فرع مطعم يصل المطبخ عند قبوله بطلب مطعم مربوط به */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->foreignId('online_order_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_order_id');
        });
    }
};
