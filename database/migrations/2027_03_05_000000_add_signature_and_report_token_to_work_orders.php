<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** توقيع العميل المرسوم على حالة الاستلام، ورمز رابط تقرير الفحص العام للعميل (TAS-3285) */
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->string('approved_signature')->nullable()->after('approved_name');
            $t->string('report_token', 40)->nullable()->unique()->after('upload_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropUnique(['report_token']);
            $t->dropColumn(['approved_signature', 'report_token']);
        });
    }
};
