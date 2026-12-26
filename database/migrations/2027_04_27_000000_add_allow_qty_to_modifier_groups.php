<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تكرار الخيار بعدد (TAS-3640): في مجموعة allow_qty يختار العميل كمية من كل خيار (كلاسيك 2، ماربل 3…)،
 * والحدّان min_select وmax_select على مجموع الكميات، وmax_qty حد اختياري لكل خيار.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modifier_groups', function (Blueprint $table) {
            $table->boolean('allow_qty')->default(false)->after('max_select');
        });
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_qty')->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('modifier_options', fn (Blueprint $table) => $table->dropColumn('max_qty'));
        Schema::table('modifier_groups', fn (Blueprint $table) => $table->dropColumn('allow_qty'));
    }
};
