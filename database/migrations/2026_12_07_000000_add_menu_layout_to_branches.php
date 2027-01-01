<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// منيو الفرع (TAS-2947): null = يتبع المنيو الافتراضي للمنشأة (establishments.settings.menu_layout)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('menu_layout')->nullable()->after('menu_ordering');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('menu_layout');
        });
    }
};
