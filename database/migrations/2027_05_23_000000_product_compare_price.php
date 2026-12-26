<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** السعر قبل الخصم (TAS-3771): يظهر مشطوبًا بجانب سعر البيع في المتجر حين يكون أكبر منه ولا يوجد عرض تلقائي */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('compare_price', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('compare_price');
        });
    }
};
