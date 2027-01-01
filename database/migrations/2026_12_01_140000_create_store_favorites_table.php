<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مفضلة عميل المتجر الإلكتروني (TAS-2776): لكل متجر ولكل عميل، والصنف هو الصنف الرئيسي أو قالب المتغيرات */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // متى رأى العميل الصنف نافدًا في المفضلة؛ عودته للتوفر تُظهر تنبيهًا مرة واحدة
            $table->timestamp('out_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['online_store_id', 'party_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_favorites');
    }
};
