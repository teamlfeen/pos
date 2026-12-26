<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بيانات جهاز التطبيق على جلسته (TAS-3482): الطراز والأندرويد ونسخة التطبيق ونسخة محرك الويب (Android System WebView)،
 * يرسلها التطبيق من POST /api/v1/device-info، فيراها التاجر في حسابه والمنصة في سجل المتجر.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_sessions', function (Blueprint $t) {
            $t->json('device')->nullable()->after('user_agent');
        });
    }

    public function down(): void
    {
        Schema::table('api_sessions', function (Blueprint $t) {
            $t->dropColumn('device');
        });
    }
};
