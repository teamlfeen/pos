<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * محلات الهدايا والورد (TAS-2934): موعد تسليم الطلب (اليوم والنافذة الزمنية) في عمودين لجدول التوصيل وسعة النوافذ،
 * وصورة لكل خيار من خيارات الإضافات (تصميم الباقة: اللون والحجم والتغليف).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $t) {
            $t->date('deliver_on')->nullable();
            $t->string('deliver_window', 11)->nullable();
            $t->index(['online_store_id', 'deliver_on']);
        });
        Schema::table('modifier_options', function (Blueprint $t) {
            $t->string('image')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $t) {
            $t->dropIndex(['online_store_id', 'deliver_on']);
            $t->dropColumn(['deliver_on', 'deliver_window']);
        });
        Schema::table('modifier_options', function (Blueprint $t) {
            $t->dropColumn('image');
        });
    }
};
