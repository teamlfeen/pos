<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نوع فرع النادي وفئة صالته (TAS-3623): club_gender (male | female | mixed، وnull = لم يُحدَّد = مختلط)،
 * وclub_tier (economy | standard | premium). والباقة تُقصر على فئات صالات (tiers، وفارغ = كل الفئات).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->string('club_gender', 6)->nullable();
            $t->string('club_tier', 10)->nullable();
        });
        Schema::table('gym_plans', function (Blueprint $t) {
            $t->json('tiers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gym_plans', fn (Blueprint $t) => $t->dropColumn('tiers'));
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn(['club_gender', 'club_tier']));
    }
};
