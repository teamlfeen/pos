<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أوامر الشراء للموردين: مسودة → مرسل → استلام جزئي/كامل (كل استلام = فاتورة مشتريات) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('location_id')->constrained(); // يستلم في
            $t->foreignId('party_id')->constrained(); // المورد
            $t->string('number', 40);
            $t->string('status', 20)->default('draft'); // draft|sent|partial|received|closed|cancelled
            $t->date('order_date');
            $t->date('expected_on')->nullable();
            $t->string('supplier_reference', 60)->nullable(); // رقم عرض المورد
            $t->string('payment_terms', 120)->nullable();
            $t->text('notes')->nullable();
            $t->text('terms')->nullable();
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('vat', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->default(0);
            $t->string('public_token', 40)->nullable()->unique();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('supplier_seen_at')->nullable();
            $t->string('close_reason', 255)->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('unit_name', 50);
            $t->decimal('unit_factor', 14, 4)->default(1);
            $t->decimal('quantity', 14, 3);
            $t->decimal('received_quantity', 14, 3)->default(0);
            $t->decimal('unit_cost', 14, 4); // قبل الضريبة لوحدة الشراء
            $t->decimal('vat_rate', 5, 2)->default(0);
            $t->decimal('vat', 14, 2)->default(0);
            $t->decimal('line_total', 14, 2)->default(0);
            $t->string('description', 500)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::table('purchases', function (Blueprint $t) {
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('purchase_items', function (Blueprint $t) {
            $t->foreignId('purchase_order_item_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_order_item_id'));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_order_id'));
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
