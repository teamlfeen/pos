<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** وصف الصنف، وهل يُباع ويُشترى (صنف للاستهلاك الداخلي لا يظهر في نقطة البيع، وصنف مصنّع لا يظهر في المشتريات) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name_en');
            $table->boolean('is_sellable')->default(true)->after('is_active');
            $table->boolean('is_purchasable')->default(true)->after('is_sellable');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['description', 'is_sellable', 'is_purchasable']));
    }
};
