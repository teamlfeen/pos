<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحات المتجر بالأقسام (TAS-2837): الأقسام المرتبة (blocks)، وأين تظهر الصفحة (show_in: menu|footer|top)،
 * والقالب الذي بدأت منه. النص القديم (body) يبقى للصفحات السابقة ويصير اختياريًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_pages', function (Blueprint $table) {
            $table->json('blocks')->nullable()->after('body_en');
            $table->json('show_in')->nullable()->after('blocks');
            $table->string('template', 20)->nullable()->after('show_in');
            $table->text('body')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('store_pages', function (Blueprint $table) {
            $table->dropColumn(['blocks', 'show_in', 'template']);
        });
    }
};
