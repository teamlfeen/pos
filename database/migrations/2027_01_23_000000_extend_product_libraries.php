<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مكتبة المنتجات الشاملة (TAS-2983): مصدر المكتبة وتاريخ آخر تحديث وتقدّم الاستيراد،
 * والبحث بالباركود لكل المتاجر (barcode_lookup)، والعلامة التجارية ورابط الصورة الأصلية
 * ونص بحث مطبّع لكل صنف (عمود واحد يُبحث فيه بدل عدة أعمدة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_libraries', function (Blueprint $table) {
            $table->string('source', 30)->default('manual'); // manual | openfoodfacts
            $table->boolean('barcode_lookup')->default(false); // يُقترح صنفها بمسح الباركود ولو لم تُفعَّل المكتبة
            $table->timestamp('synced_at')->nullable();
            $table->json('sync')->nullable(); // تقدّم الاستيراد: البادئات المتبقية والصفحة والأعداد
        });

        Schema::table('product_library_items', function (Blueprint $table) {
            $table->string('brand', 120)->nullable();
            $table->string('image_url', 500)->nullable(); // صورة المصدر، تُنزَّل وتُحفظ عند أول إضافة
            $table->text('search')->nullable();
            $table->index(['product_library_id', 'adopted']);
        });

        foreach (DB::table('product_library_items')->select('id', 'name', 'name_en', 'category', 'category_en')->orderBy('id')->cursor() as $row) {
            DB::table('product_library_items')->where('id', $row->id)->update(['search' => \App\Models\ProductLibraryItem::fold(implode(' ', [$row->name, $row->name_en, $row->category, $row->category_en]))]);
        }
    }

    public function down(): void
    {
        Schema::table('product_library_items', function (Blueprint $table) {
            $table->dropIndex(['product_library_id', 'adopted']);
            $table->dropColumn(['brand', 'image_url', 'search']);
        });
        Schema::table('product_libraries', function (Blueprint $table) {
            $table->dropColumn(['source', 'barcode_lookup', 'synced_at', 'sync']);
        });
    }
};
