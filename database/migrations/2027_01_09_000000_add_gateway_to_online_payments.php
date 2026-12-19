<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// الدفعة التي مرت عبر بوابة دفع لفين (TAS-2851 المرحلة 3): gateway = lfeen، وgateway_id = pay_… لديها.
// null = مباشرة إلى المزود (HyperPay أو تابي أو تمارا) كما كانت
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('gateway', 16)->nullable()->after('provider');
            $table->index(['gateway', 'gateway_id']);
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex(['gateway', 'gateway_id']);
            $table->dropColumn('gateway');
        });
    }
};
