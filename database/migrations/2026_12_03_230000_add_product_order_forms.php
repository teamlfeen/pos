<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نموذج الطلب لكل منتج (TAS-2924): الحقول المخصصة والخدمات الإضافية المسعّرة وإعدادات التنفيذ في products.order_form،
 * ونسخة ما اختاره العميل في online_order_items.form، والمرفقات الخاصة في order_uploads (تُربط بالطلب عند إرساله).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->json('order_form')->nullable();
        });
        Schema::table('online_order_items', function (Blueprint $t) {
            $t->json('form')->nullable();
        });
        Schema::create('order_uploads', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('field_key', 20);
            $t->string('owner', 60)->index();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('path');
            $t->string('name', 190);
            $t->string('mime', 120)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_uploads');
        Schema::table('online_order_items', fn (Blueprint $t) => $t->dropColumn('form'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('order_form'));
    }
};
