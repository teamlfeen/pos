<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إعادة تقييم المخزون عند تغيّر متوسط التكلفة (BUG-3571): تغيير التكلفة يدويًا والرصيد غير صفري،
 * أو شراء على رصيد سالب، يغيّر قيمة الكمية الموجودة؛ كل تغيير سجلّ بقيمته، وقيده المخزون مقابل تسويات المخزون.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_revaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('old_cost', 15, 4);
            $table->decimal('new_cost', 15, 4);
            $table->decimal('value', 15, 2);
            $table->string('reason', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_revaluations');
    }
};
