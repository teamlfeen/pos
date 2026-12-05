<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مكتبات المنتجات الجاهزة على مستوى المنصة (TAS-2978): مكتبة لكل نشاط بأصنافها وأسعارها المقترحة من السوق.
 * لا تُنسخ إلى حساب التاجر: يفعّلها (establishments.settings.product_libraries) فتظهر أصنافها في البحث،
 * ويُنشأ الصنف في حسابه عند اختياره أو مسح باركوده.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_libraries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('description', 255)->nullable();
            $table->json('kinds')->nullable(); // أنشطة ActivityCatalog التي تُقترح لها
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_library_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_library_id')->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('name_en', 255)->nullable();
            $table->string('barcode', 64)->nullable()->index();
            $table->string('category', 100)->nullable();
            $table->string('category_en', 100)->nullable();
            $table->decimal('net_amount', 12, 3)->nullable();
            $table->string('net_unit', 4)->nullable(); // Product::NET_UNITS
            $table->string('unit', 10)->default('pcs'); // Product::UNIT_CODES
            $table->decimal('price', 12, 2)->default(0); // السعر المقترح شاملًا الضريبة
            $table->string('image_path', 120)->nullable();
            $table->unsignedInteger('adopted')->default(0); // عدد المتاجر التي أضافته
            $table->timestamps();
            $table->index(['product_library_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_library_items');
        Schema::dropIfExists('product_libraries');
    }
};
