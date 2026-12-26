<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** صفحة الفروع العامة (TAS-3204): رابطها المختصر ‎/b/{branches_slug}، وإعدادها في settings.branches_page */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('branches_slug', 40)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropUnique(['branches_slug']);
            $table->dropColumn('branches_slug');
        });
    }
};
