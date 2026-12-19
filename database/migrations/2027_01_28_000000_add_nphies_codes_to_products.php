<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الترميز لمنصة نفيس (TAS-3063): رمز الخدمة في الترميز السعودي الموحد للفوترة (SBS) ونوعه لكل خدمة أو فحص أو إجراء.
 * الأدوية ترمَّز برقم التسجيل في هيئة الغذاء والدواء (sfda_no من TAS-2980)، وترخيص المنشأة ورقمها في نفيس في إعدادات المنشأة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('sbs_code', 30)->nullable()->after('sfda_no');
            $t->string('nphies_type', 20)->nullable()->after('sbs_code'); // مفتاح من Nphies\Codes::ITEM_TYPES
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['sbs_code', 'nphies_type']);
        });
    }
};
