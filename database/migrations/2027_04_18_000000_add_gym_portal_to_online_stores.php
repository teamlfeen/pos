<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بوابة مشتركي النادي (TAS-3618): سجل داخلي يخدم fit.lfeen.com/{slug} بقالب البوابة، لا متجر يراه التاجر في متاجره
 * ولا يفتح على نطاق المتجر
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->boolean('gym_portal')->default(false)->after('payment_only');
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->dropColumn('gym_portal');
        });
    }
};
