<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // وحدات الصنف (علبة/كرتون: معامل بالوحدة الأساسية وسعر وباركود) وسعر لكل فرع. المخزون دائماً بالوحدة الأساسية
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->decimal('factor', 12, 3); // كم وحدة أساسية
            $table->decimal('price', 14, 2)->nullable(); // فاضي = المعامل × سعر الأساس
            $table->decimal('cost', 14, 4)->nullable(); // تكلفة الشراء المقترحة لهذه الوحدة
            $table->string('barcode', 64)->nullable();
            $table->boolean('is_default_purchase')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['establishment_id', 'barcode']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('branch_pricing')->default(false)->after('price');
        });

        // سعر الفرع: product_unit_id فاضي = الوحدة الأساسية
        Schema::create('product_branch_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('price', 14, 2);
            $table->unique(['product_id', 'branch_id', 'product_unit_id'], 'product_branch_prices_unique');
        });

        foreach (['invoice_items', 'purchase_items'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->unsignedBigInteger('product_unit_id')->nullable();
                $table->string('unit_name', 40)->nullable();
                $table->decimal('unit_factor', 12, 3)->default(1);
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'purchase_items'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn(['product_unit_id', 'unit_name', 'unit_factor']));
        }
        Schema::dropIfExists('product_branch_prices');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('branch_pricing'));
        Schema::dropIfExists('product_units');
    }
};
