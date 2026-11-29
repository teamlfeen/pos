<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** قائمة الطعام: الأسماء بالإنجليزية (التصنيف والوصف والإضافات)، وشارات الصنف وسعراته */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->string('name_en', 100)->nullable()->after('name'));
        Schema::table('products', function (Blueprint $t) {
            $t->text('description_en')->nullable()->after('description');
            $t->json('menu_tags')->nullable();
            $t->unsignedSmallInteger('calories')->nullable();
        });
        Schema::table('modifier_groups', fn (Blueprint $t) => $t->string('name_en', 80)->nullable()->after('name'));
        Schema::table('modifier_options', fn (Blueprint $t) => $t->string('name_en', 80)->nullable()->after('name'));
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('name_en'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['description_en', 'menu_tags', 'calories']));
        Schema::table('modifier_groups', fn (Blueprint $t) => $t->dropColumn('name_en'));
        Schema::table('modifier_options', fn (Blueprint $t) => $t->dropColumn('name_en'));
    }
};
