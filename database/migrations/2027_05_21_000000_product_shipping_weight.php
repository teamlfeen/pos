<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * وزن الصنف للشحن (TAS-3774): اختياري بالكيلوجرام، ووزن الشحنة = مجموع (الكمية × الوزن)،
 * وما لا وزن له يبقى على التقدير الحالي لكل قطعة (ShippingCarrier::weightFor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('weight', 9, 3)->nullable()->after('cost');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('weight');
        });
    }
};
