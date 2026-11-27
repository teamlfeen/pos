<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الدفعات وتاريخ الصلاحية (أدوية، أغذية، مستحضرات): الصنف المتتبَّع يُستلم بدفعة وتاريخ انتهاء،
 * ويخرج بالأقرب انتهاءً أولاً (FEFO)، وكل حركة مخزون تسجّل أي دفعة أخذت منها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('track_batches')->default(false)->after('type');
        });
        Schema::table('purchase_items', function (Blueprint $t) {
            $t->string('batch_no', 40)->nullable();
            $t->date('expires_on')->nullable();
        });
        Schema::create('stock_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->string('batch_no', 40);
            $t->date('expires_on')->nullable();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->date('received_on')->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'location_id', 'batch_no']);
            $t->index(['location_id', 'expires_on']);
        });
        Schema::create('stock_batch_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_batch_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batch_moves');
        Schema::dropIfExists('stock_batches');
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn(['batch_no', 'expires_on']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('track_batches'));
    }
};
