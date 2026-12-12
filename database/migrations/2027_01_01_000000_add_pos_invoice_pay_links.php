<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رابط الدفع من نقطة البيع (TAS-3003): رابط LFEEN Pay لفاتورة صادرة على حساب العميل، بدل طلب المتجر.
 * pay_requests.invoice_id والطرق التي اختارها الكاشير وجوال العميل والمبلغ، وonline_payments.invoice_id للدفعة نفسها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->foreignId('online_order_id')->nullable()->change();
            $table->foreignId('invoice_id')->nullable()->after('online_order_id')->constrained()->cascadeOnDelete();
            $table->json('methods')->nullable();
            $table->string('phone', 20)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->index(['invoice_id', 'status']);
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->dropIndex(['invoice_id', 'status']);
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropColumn(['methods', 'phone', 'amount']);
        });
    }
};
