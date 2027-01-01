<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** اسم المتجر الإلكتروني بالإنجليزية (TAS-2748): يُعرض في الواجهة غير العربية بدل الاسم العربي */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->string('name_en', 120)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->dropColumn('name_en');
        });
    }
};
