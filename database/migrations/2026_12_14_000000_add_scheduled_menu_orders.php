<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الطلب المجدول من المنيو: طلب المطعم يُحفظ محجوزًا ولا يصل المطبخ حتى release_at (الموعد ناقص مدة التحضير)،
     * ويرسله الأمر restaurant:release-scheduled كل دقيقة.
     */
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->timestamp('release_at')->nullable()->after('held');
            $table->index(['held', 'release_at']);
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropIndex(['held', 'release_at']);
            $table->dropColumn('release_at');
        });
    }
};
