<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تفاصيل الباقة (TAS-3621): الفئة العمرية، والمرافق المشمولة (مفاتيح من مرافق النادي، وفارغ = كلها)،
 * والخدمات المجانية بعددها ({مفتاح: عدد}). وتحمل العضوية رصيد هذه الخدمات ({مفتاح: {name, name_en, total, used}})،
 * ومحاولة الدخول مرفقها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_plans', function (Blueprint $t) {
            $t->unsignedTinyInteger('min_age')->nullable();
            $t->unsignedTinyInteger('max_age')->nullable();
            $t->json('facilities')->nullable();
            $t->json('perks')->nullable();
        });
        Schema::table('gym_memberships', function (Blueprint $t) {
            $t->json('perks')->nullable();
        });
        Schema::table('gym_checkins', function (Blueprint $t) {
            $t->string('facility', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gym_checkins', fn (Blueprint $t) => $t->dropColumn('facility'));
        Schema::table('gym_memberships', fn (Blueprint $t) => $t->dropColumn('perks'));
        Schema::table('gym_plans', fn (Blueprint $t) => $t->dropColumn(['min_age', 'max_age', 'facilities', 'perks']));
    }
};
