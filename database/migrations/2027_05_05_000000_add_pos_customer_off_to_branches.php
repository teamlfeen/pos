<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** أنواع الطلب التي أخفى فيها التاجر حقل العميل في نقطة بيع المطعم (TAS-3699): null = الحقل ظاهر في كل الأنواع */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('pos_customer_off')->nullable()->after('pos_services');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('pos_customer_off');
        });
    }
};
