<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «نبّهني عند التوفر» في المتجر الإلكتروني (TAS-2781): طلب لكل صنف ووسيلة اتصال في المتجر.
 * الصنف هو المتغير المحدد، أو قالب المتغيرات (أي خيار منه)، أو الصنف المفرد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            // وسيلة الاتصال الموحّدة (p:05… أو e:…) لمنع تكرار الطلب
            $table->string('contact', 160);
            $table->string('locale', 5)->default('ar');
            $table->string('ip', 45)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['online_store_id', 'product_id', 'contact']);
            $table->index(['product_id', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};
