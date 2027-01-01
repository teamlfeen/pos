<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3702: كود خصم على الفاتورة كاملة (نوعا العرض order_percent وorder_amount) بحد أدنى للفاتورة وسقف للخصم.
 * (إظهار أزرار الخصم في نقطة البيع في سياسات البيع: settings.policies.pos.discounts)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->decimal('min_total', 12, 2)->nullable();
            $table->decimal('max_discount', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn(['min_total', 'max_discount']);
        });
    }
};
