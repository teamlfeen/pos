<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** أنواع الطلب التي يقدّمها الفرع في نقطة بيع المطعم (TAS-3699): null = الأنواع كلها كما كان */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('pos_services')->nullable()->after('menu_ordering');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('pos_services');
        });
    }
};
