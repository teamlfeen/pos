<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الحد الأعلى للنقد في عهدة الموظف (مندوب/محصّل): التحصيل النقدي الميداني يتوقف عنده، وتنبيه للمدير لو تجاوزه */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->decimal('custody_limit', 14, 2)->nullable()->after('phone'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('custody_limit'));
    }
};
