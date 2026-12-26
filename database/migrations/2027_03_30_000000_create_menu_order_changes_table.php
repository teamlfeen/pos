<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تعديل الطلبات المجدولة من المنيو (TAS-3403): عرض تعديل من التاجر يقبله العميل أو يرفضه، أو طلب تعديل من العميل يقرره التاجر.
 * before وafter: {items, total, at, time, notes}، وdiff = الفرق في الإجمالي (موجب = يُحصّل، وسالب = يُرد).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_order_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_request_id')->constrained()->cascadeOnDelete();
            $table->string('proposed_by', 10); // merchant | customer
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // موظف التاجر صاحب العرض
            $table->string('status', 20)->default('pending'); // pending | awaiting_payment | accepted | rejected | expired | cancelled
            $table->string('reason', 300)->nullable();
            $table->json('before');
            $table->json('after');
            $table->decimal('diff', 12, 2)->default(0);
            $table->foreignId('pay_request_id')->nullable()->constrained()->nullOnDelete(); // تحصيل الفرق
            $table->decimal('refunded', 12, 2)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete(); // موظف التاجر، وnull = العميل
            $table->timestamps();
            $table->index(['table_request_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_order_changes');
    }
};
