<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مقارنة المنتجات في المتجر (TAS-2936): الأقسام التي تُقارن منتجاتها، والحقول، و«شوهدت مؤخرًا».
 * عمود مستقل عن design لأن حفظ التصميم يعيد بناءه كاملًا، والمقارنة إعداد واحد للمتجر لا لكل جهاز.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->json('compare_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->dropColumn('compare_settings');
        });
    }
};
