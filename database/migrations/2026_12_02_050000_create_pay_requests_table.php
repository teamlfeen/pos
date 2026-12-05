<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LFEEN Pay (TAS-2824): رابط دفع جاهز لطلب ينتظر الدفع، يرسله العميل أو المتجر لمن يدفع عنه.
 * يُدفع مرة واحدة، وحالته open | paid | expired | cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('source', 10); // customer | merchant
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_name', 120)->nullable();
            $table->string('message', 300)->nullable();
            $table->string('status', 12)->default('open');
            $table->timestamp('expires_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['online_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_requests');
    }
};
