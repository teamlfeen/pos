<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** مكافآت هدف الشراء: كل هدف مكتمل في الفترة يُكافأ مرة واحدة (نقاط أو قسيمة) */
    public function up(): void
    {
        Schema::create('customer_goal_rewards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $t->string('period_key', 10);
            $t->unsignedSmallInteger('cycle');
            $t->decimal('goal_amount', 12, 2);
            $t->string('reward_type', 10);
            $t->unsignedInteger('points')->default(0);
            $t->decimal('amount', 12, 2)->default(0);
            $t->foreignId('gift_card_id')->nullable()->constrained('gift_cards')->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->timestamps();
            $t->unique(['party_id', 'period_key', 'cycle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_goal_rewards');
    }
};
