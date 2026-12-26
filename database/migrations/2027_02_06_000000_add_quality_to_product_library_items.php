<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * جودة مكتبة المنتجات (TAS-3103): العلامة بالإنجليزية وعدد العبوات في الكرتون، وما يطلبه كل مكتبة (العلامة والحجم)،
 * ونتيجة الفحص لكل صنف: issues (أسباب المخالفة) وis_valid. البحث بالاسم يعرض المطابق للقاعدة فقط،
 * والمخالف يبقى للبحث بالباركود حتى يُصحَّح (php artisan library:audit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_libraries', function (Blueprint $table) {
            $table->boolean('requires_brand')->default(true);
            $table->boolean('requires_size')->default(true);
        });

        Schema::table('product_library_items', function (Blueprint $table) {
            $table->string('brand_en', 120)->nullable();
            $table->unsignedSmallInteger('pack')->nullable(); // عبوة × عدد: 330 مل × 40
            $table->json('issues')->nullable();
            $table->boolean('is_valid')->default(false);
            $table->index(['product_library_id', 'is_valid']);
        });
    }

    public function down(): void
    {
        Schema::table('product_library_items', function (Blueprint $table) {
            $table->dropIndex(['product_library_id', 'is_valid']);
            $table->dropColumn(['brand_en', 'pack', 'issues', 'is_valid']);
        });
        Schema::table('product_libraries', function (Blueprint $table) {
            $table->dropColumn(['requires_brand', 'requires_size']);
        });
    }
};
