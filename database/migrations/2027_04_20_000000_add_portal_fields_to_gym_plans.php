<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بطاقة الباقة في بوابة النادي (TAS-3619): مزايا يكتبها التاجر سطرًا سطرًا بالعربية والإنجليزية،
 * وشارة تميّز الباقة (الأكثر طلبًا، الأوفر، جديدة)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_plans', function (Blueprint $t) {
            $t->json('features')->nullable()->after('description_en');
            $t->json('features_en')->nullable()->after('features');
            $t->string('badge', 12)->nullable()->after('features_en');
        });
    }

    public function down(): void
    {
        Schema::table('gym_plans', function (Blueprint $t) {
            $t->dropColumn(['features', 'features_en', 'badge']);
        });
    }
};
