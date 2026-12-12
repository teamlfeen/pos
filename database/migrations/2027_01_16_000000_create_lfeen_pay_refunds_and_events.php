<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// بوابة دفع لفين (TAS-3040): الاستردادات المحفوظة محليًا بحالتها (pending حتى يصل refund.succeeded أو refund.failed)،
// والأحداث المستلمة بمعرّفها Lfeen-Event-Id فلا يُعالج الحدث مرتين
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lfeen_pay_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_payment_id')->constrained()->cascadeOnDelete();
            $table->string('refund_id', 60)->nullable()->unique();
            $table->decimal('amount', 12, 2);
            $table->string('status', 12)->default('pending');
            $table->string('reason', 200)->nullable();
            $table->string('failure_message', 250)->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->index(['online_payment_id', 'status']);
        });

        Schema::create('lfeen_pay_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 80)->unique();
            $table->string('type', 60);
            $table->boolean('livemode')->default(false);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lfeen_pay_events');
        Schema::dropIfExists('lfeen_pay_refunds');
    }
};
