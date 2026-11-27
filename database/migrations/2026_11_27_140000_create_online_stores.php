<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // متجر إلكتروني لكل فرع: رابط عام /s/{slug}، والطلبات تتجهز من موقع (معرض/مستودع) الفرع
        Schema::create('online_stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 40)->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('pickup')->default(true);
            $table->boolean('delivery')->default(false);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('free_delivery_over', 14, 2)->nullable();
            $table->decimal('min_order', 14, 2)->default(0);
            $table->unsignedSmallInteger('prep_minutes')->default(30);
            $table->string('phone', 20)->nullable(); // واتساب/اتصال للعميل
            $table->string('notice', 500)->nullable(); // رسالة أعلى المتجر (ساعات العمل، مناطق التوصيل)
            $table->timestamps();
        });

        Schema::create('online_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 40);
            $table->string('public_token', 40)->unique();
            $table->string('customer_name', 120);
            $table->string('customer_phone', 20);
            $table->string('fulfilment', 20)->default('pickup'); // pickup | delivery
            $table->string('address', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 30)->default('new'); // new | accepted | ready | out_for_delivery | completed | cancelled
            $table->decimal('subtotal', 14, 2)->default(0); // الأصناف (شامل الضريبة)
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('cancel_reason')->nullable();
            $table->string('cancelled_by', 20)->nullable(); // store | customer
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('out_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('online_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('unit_name', 40)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_factor', 14, 4)->default(1);
            $table->decimal('price', 14, 2); // سعر الوحدة وقت الطلب (بنفس أسلوب المنشأة: شامل/غير شامل)
            $table->decimal('discount', 14, 2)->default(0); // العرض الترويجي وقت الطلب
            $table->string('promotion_name')->nullable();
            $table->decimal('line_total', 14, 2);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('online_order_id')->nullable()->after('invoice_request_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('online_order_id'));
        Schema::dropIfExists('online_order_items');
        Schema::dropIfExists('online_orders');
        Schema::dropIfExists('online_stores');
    }
};
