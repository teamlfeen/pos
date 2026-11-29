<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** وقت بدء العمل على الأمر (للسجل الزمني في صفحة التفاصيل) */
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable()->after('promised_on');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropColumn('started_at');
        });
    }
};
