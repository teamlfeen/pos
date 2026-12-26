<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مدن منطقة التوصيل من قائمة المدن السعودية (TAS-3388): الاسم الحر صار اختياريًا ويُشتق من المدن */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_store_zones', function (Blueprint $table) {
            $table->json('cities')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('online_store_zones', function (Blueprint $table) {
            $table->dropColumn('cities');
        });
    }
};
