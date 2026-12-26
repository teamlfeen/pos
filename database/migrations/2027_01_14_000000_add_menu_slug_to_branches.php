<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** امتداد المنيو الإلكتروني لكل فرع (TAS-3044): menu.lfeen.com/{menu_slug} بدل الرمز العشوائي */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', fn (Blueprint $t) => $t->string('menu_slug', 30)->nullable()->unique()->after('menu_token'));
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->dropUnique(['menu_slug']);
            $t->dropColumn('menu_slug');
        });
    }
};
