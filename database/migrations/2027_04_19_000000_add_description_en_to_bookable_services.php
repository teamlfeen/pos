<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** وصف الخدمة بالإنجليزية (TAS-3618): صفحة الحجز وبوابة النادي بالإنجليزية لا تعرض وصفًا عربيًا */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookable_services', function (Blueprint $t) {
            $t->string('description_en', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('bookable_services', function (Blueprint $t) {
            $t->dropColumn('description_en');
        });
    }
};
