<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حقول تطلبها مطالبة نفيس المهنية (TAS-3063، الملف professional-claim): قصة المرض الحالي والفحص السريري في الزيارة،
 * والمهنة والحالة الاجتماعية في ملف المريض (إلزاميتان في ملف تعريف المريض).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_visits', function (Blueprint $t) {
            $t->string('history', 1000)->nullable()->after('complaint'); // قصة المرض الحالي
            $t->string('exam', 1000)->nullable()->after('history'); // الفحص السريري
        });
        Schema::table('patient_profiles', function (Blueprint $t) {
            $t->string('occupation', 20)->nullable()->after('nationality'); // مفتاح من PatientProfile::OCCUPATIONS
            $t->string('marital', 2)->nullable()->after('occupation'); // مفتاح من PatientProfile::MARITAL
        });
    }

    public function down(): void
    {
        Schema::table('medical_visits', fn (Blueprint $t) => $t->dropColumn(['history', 'exam']));
        Schema::table('patient_profiles', fn (Blueprint $t) => $t->dropColumn(['occupation', 'marital']));
    }
};
