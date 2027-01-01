<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3723 (طلب حسن 21/12): نوع خدمة الشحن لكل شركة في قائمة المنصة (سريع، اعتيادي، اقتصادي، مبرّد، دولي)،
 * فيرى التاجر الشركات مجمّعة حسبه. null = النوع الافتراضي للشركة من PlatformCarrier::SERVICE_DEFAULTS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_carriers', function (Blueprint $table) {
            $table->string('service', 20)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('platform_carriers', fn (Blueprint $table) => $table->dropColumn('service'));
    }
};
