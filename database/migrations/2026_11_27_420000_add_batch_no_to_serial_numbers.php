<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** دفعة/لوت التصنيع للقطعة المرقمة (يُكتب وقت الاستلام) — عشان الاستدعاء بالدفعة يوصل لنفس القطع المباعة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serial_numbers', function (Blueprint $t) {
            $t->string('batch_no', 40)->nullable()->after('serial');
            $t->index(['product_id', 'batch_no']);
        });
    }

    public function down(): void
    {
        Schema::table('serial_numbers', function (Blueprint $t) {
            $t->dropIndex(['product_id', 'batch_no']);
            $t->dropColumn('batch_no');
        });
    }
};
