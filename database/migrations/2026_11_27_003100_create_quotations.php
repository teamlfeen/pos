<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // عرض سعر (QT-) يتأكد إلى أمر بيع (SO-) يحجز الكمية من المستودع، ثم يتحول لفاتورة
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete(); // المستودع اللي يُحجز منه
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->string('buyer_name', 150)->nullable();
            $t->string('buyer_phone', 30)->nullable();
            $t->string('number', 40);
            $t->string('order_number', 40)->nullable();
            $t->string('status', 20)->default('draft'); // draft | sent | accepted | ordered | invoiced | rejected | cancelled
            $t->date('issued_on');
            $t->date('valid_until')->nullable();
            $t->date('delivery_on')->nullable();
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('vat', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->default(0);
            $t->text('notes')->nullable();
            $t->text('terms')->nullable();
            $t->string('public_token', 40)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->string('accepted_via', 10)->nullable(); // staff | link
            $t->timestamp('ordered_at')->nullable();
            $t->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('close_reason', 255)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('source_id')->nullable()->constrained('quotations')->nullOnDelete(); // نسخة من عرض سابق
            $t->timestamps();
            $t->index(['establishment_id', 'status']);
            $t->index(['location_id', 'status']);
        });

        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('unit_name', 50)->nullable();
            $t->decimal('unit_factor', 12, 4)->default(1);
            $t->decimal('quantity', 14, 3);
            $t->decimal('list_price', 14, 4); // السعر كما أُدخل (شامل/غير شامل حسب المنشأة)
            $t->boolean('price_locked')->default(false); // سعر معدّل يدوياً
            $t->decimal('unit_price', 14, 4); // قبل الضريبة
            $t->decimal('discount', 14, 2)->default(0); // الخصم اليدوي
            $t->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $t->string('promotion_name')->nullable();
            $t->decimal('promotion_discount', 14, 2)->default(0);
            $t->decimal('vat_rate', 6, 2)->default(0);
            $t->decimal('vat', 14, 2)->default(0);
            $t->decimal('net', 14, 2)->default(0);
            $t->decimal('line_total', 14, 2)->default(0);
            $t->string('description', 500)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::table('customer_deposits', function (Blueprint $t) {
            $t->foreignId('quotation_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_id'));
        Schema::table('customer_deposits', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_id'));
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }
};
