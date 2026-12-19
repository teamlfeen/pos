<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحة «النطاقات» (TAS-2769): حالة شهادة الأمان لكل نطاق (آخر فحص ناجح وسبب الفشل)،
 * والتحويل: روابط المتجر أو المنيو على نطاق المنصة تُحوَّل إلى النطاق الخاص حين يكون مفعّلًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishment_domains', function (Blueprint $t) {
            $t->timestamp('ssl_ok_at')->nullable()->after('error');
            $t->string('ssl_error', 255)->nullable()->after('ssl_ok_at');
            $t->boolean('redirect')->default(false)->after('ssl_error');
        });
    }

    public function down(): void
    {
        Schema::table('establishment_domains', function (Blueprint $t) {
            $t->dropColumn(['ssl_ok_at', 'ssl_error', 'redirect']);
        });
    }
};
