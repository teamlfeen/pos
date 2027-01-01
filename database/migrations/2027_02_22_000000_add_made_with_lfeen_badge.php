<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شارة «صُنع بحب في لفين» أسفل كل متجر (TAS-3191): نقرات كل متجر، والمتجر الذي جاء منه المشترك الجديد
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->unsignedInteger('badge_clicks')->default(0);
            $table->foreignId('referred_by_establishment_id')->nullable()->constrained('establishments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_establishment_id');
            $table->dropColumn('badge_clicks');
        });
    }
};
