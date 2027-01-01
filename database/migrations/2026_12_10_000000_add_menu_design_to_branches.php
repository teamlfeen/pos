<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// تصميم منيو الفرع (TAS-2963): null = يتبع تصميم المنشأة (establishments.settings.menu_design)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('menu_design')->nullable()->after('menu_layout');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('menu_design');
        });
    }
};
