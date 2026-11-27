<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سجل مبيعات شهري سابق (مستورد من نظام قديم): كمية الصنف المباعة في كل شهر قبل بدء العمل على النظام،
 * عشان تحليل الموسمية يشتغل من أول يوم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->char('month', 7); // YYYY-MM
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
            $t->unique(['product_id', 'location_id', 'month']);
            $t->index(['establishment_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_history');
    }
};
