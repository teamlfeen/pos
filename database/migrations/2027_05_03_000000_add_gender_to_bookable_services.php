<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** الخدمة مخصصة لجنس (TAS-3622): حصص السيدات لا تظهر للرجال في بوابة الحجز ولا تُحجز لهم */
    public function up(): void
    {
        Schema::table('bookable_services', function (Blueprint $table) {
            $table->string('gender', 8)->default('any')->after('gym_cover');
        });
    }

    public function down(): void
    {
        Schema::table('bookable_services', function (Blueprint $table) {
            $table->dropColumn('gender');
        });
    }
};
