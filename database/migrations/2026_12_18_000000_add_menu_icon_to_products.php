<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أيقونة الصنف في المنيو الإبداعي (TAS-2973): مفتاح من App\Support\MenuArt::ICONS */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('menu_icon', 24)->nullable()->after('menu_tags');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('menu_icon');
        });
    }
};
