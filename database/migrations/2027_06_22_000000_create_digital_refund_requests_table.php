<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طلبات استرجاع المنتجات الرقمية (TAS-3960): يطلبها العميل من صفحة طلبه حين تسمح سياسة الصنف (products.digital.refund)،
 * فيوافق التاجر (مرتجع credit_note_id ورد المبلغ) أو يرفض بسبب.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_refund_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('pending'); // pending | approved | rejected
            $t->string('reason', 500)->nullable();
            $t->json('items');
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('decision_note', 500)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->foreignId('credit_note_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_refund_requests');
    }
};
