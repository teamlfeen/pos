<?php

use App\Shipping\LegacyShipping;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الشحن في صفحة واحدة (TAS-3760): المنصة تسمح بربط حساب التاجر الخاص لكل شركة أو توقفه (own_allowed)،
 * ويُرحَّل الربط القديم «كل شركات الشحن المتاحة» إلى الشركات المفعّلة في /admin/shipping (إن وُجدت الآن، وإلا عند تفعيل أول شركة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_carriers', function (Blueprint $table) {
            $table->boolean('own_allowed')->default(true)->after('free_packaging');
        });
        LegacyShipping::migrate();
    }

    public function down(): void
    {
        Schema::table('platform_carriers', function (Blueprint $table) {
            $table->dropColumn('own_allowed');
        });
    }
};
