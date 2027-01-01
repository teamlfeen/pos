<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رفض البنك لا يُنهي دفعة لفين (TAS-3423 لدى لفين، وTAS-3425 عندنا): تبقى requires_payment ويجرّب العميل بطاقة أخرى.
 * retries_left = المحاولات الباقية بعد آخر رفض (attempts_remaining)، وسببه في result_code وresult_message، وnull = لا رفض.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->unsignedTinyInteger('retries_left')->nullable()->after('result_code');
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->dropColumn('retries_left');
        });
    }
};
