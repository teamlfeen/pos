<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أكثر من هدف شراء: كل مكافأة لهدف (g1 = الهدف الوحيد السابق)
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->string('goal_key', 12)->default('g1')->after('party_id');
        });
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->unique(['party_id', 'goal_key', 'period_key', 'cycle']);
        });
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->dropUnique(['party_id', 'period_key', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->unique(['party_id', 'period_key', 'cycle']);
        });
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->dropUnique(['party_id', 'goal_key', 'period_key', 'cycle']);
            $t->dropColumn('goal_key');
        });
    }
};
