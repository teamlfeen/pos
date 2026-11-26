<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_token', 40)->unique(); // رابط الفاتورة العام
            $table->foreignId('establishment_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('cash_register_id')->nullable()->constrained();
            $table->foreignId('register_session_id')->nullable()->constrained();
            $table->foreignId('party_id')->nullable()->constrained();
            $table->string('number', 30);
            $table->string('type', 20)->default('simplified'); // simplified | standard (ZATCA)
            $table->string('kind', 20)->default('sale'); // sale | credit_note
            $table->foreignId('original_invoice_id')->nullable()->constrained('invoices');
            $table->string('status', 20)->default('issued'); // draft | issued | void
            $table->string('payment_status', 20)->default('unpaid'); // unpaid | partial | paid
            $table->decimal('subtotal', 14, 2)->default(0); // قبل الضريبة وبعد الخصم
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('vat', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid', 14, 2)->default(0);
            $table->decimal('change_due', 14, 2)->default(0);
            $table->text('zatca_qr')->nullable(); // TLV base64
            $table->json('meta')->nullable(); // restaurant: table, order type...
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['branch_id', 'issued_at']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained();
            $table->string('name');
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 14, 4); // قبل الضريبة
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('vat', 14, 2);
            $table->decimal('line_total', 14, 2); // شامل الضريبة
            $table->decimal('unit_cost', 14, 4)->default(0);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_movement_id')->nullable()->constrained();
            $table->string('method', 20); // cash | card | transfer | credit
            $table->decimal('amount', 14, 2);
            $table->foreignId('payment_terminal_id')->nullable()->constrained();
            $table->foreignId('financial_account_id')->nullable()->constrained();
            $table->string('reference', 100)->nullable();
            $table->timestamps();
        });

        // طلب إصدار فاتورة من تطبيق الموظف إلى صندوق
        Schema::create('invoice_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('cash_register_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('party_id')->nullable()->constrained();
            $table->string('number', 30);
            $table->json('items'); // [{product_id, quantity, unit_price?, discount?}]
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending'); // pending | accepted | rejected | cancelled
            $table->foreignId('processed_by')->nullable()->constrained('users');
            $table->timestamp('processed_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained();
            $table->timestamps();
            $table->index(['cash_register_id', 'status']);
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('location_id')->constrained(); // المستودع المستلم
            $table->foreignId('party_id')->constrained(); // المورد
            $table->string('number', 30);
            $table->string('supplier_invoice_number', 50)->nullable();
            $table->string('kind', 20)->default('purchase'); // purchase | return
            $table->string('status', 20)->default('received'); // draft | received | void
            $table->string('payment_status', 20)->default('unpaid');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('vat', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid', 14, 2)->default(0);
            $table->date('purchase_date');
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 14, 4); // قبل الضريبة
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('vat', 14, 2);
            $table->decimal('line_total', 14, 2);
        });

        // ترقيم تسلسلي لكل منشأة/فرع/نوع مستند
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30); // invoice | credit_note | purchase | invoice_request | transfer
            $table->string('prefix', 10)->default('');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unique(['establishment_id', 'branch_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('invoice_requests');
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
