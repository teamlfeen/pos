<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المنتج في أكثر من تصنيف (TAS-3751): التصنيفات الإضافية في جدول ربط، ويبقى products.category_id
 * هو التصنيف الأساسي (للتقارير وأقسام المطبخ والجرد). لا تُنسخ البيانات القديمة لأن كل استعلام
 * يضم التصنيف الأساسي مع الإضافية (Product::scopeInCategory).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unique(['product_id', 'category_id']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
    }
};
