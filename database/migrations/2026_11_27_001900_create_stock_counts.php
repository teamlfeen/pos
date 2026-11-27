<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // جرد المخزون: جلسة لكل موقع، لقطة الكمية الدفترية عند البدء، والفرق يرحّل كحركة مخزون عند الاعتماد
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('location_id')->constrained();
            $table->string('number', 30);
            $table->string('status', 20)->default('open'); // open | approved | cancelled
            $table->string('scope', 20)->default('full'); // full | category
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('blind')->default(false); // إخفاء الكمية الدفترية عن العدّاد
            $table->string('notes', 500)->nullable();
            $table->decimal('shortage_value', 14, 2)->default(0);
            $table->decimal('surplus_value', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('system_quantity', 14, 3); // الدفتري وقت البدء
            $table->decimal('counted_quantity', 14, 3)->nullable(); // null = لم يُعد
            $table->decimal('variance', 14, 3)->nullable(); // يثبت عند الاعتماد
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->unique(['stock_count_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
    }
};
