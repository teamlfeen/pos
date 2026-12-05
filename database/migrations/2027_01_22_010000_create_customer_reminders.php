<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** التذكير الآلي للعملاء (TAS-2883): سجل لكل تذكير (القاعدة والعقد)، بمحاولاته وموعد المحاولة التالية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 20); // rental_pickup | rental_return
            $table->unsignedBigInteger('subject_id'); // rental_contracts.id
            $table->string('channel', 10);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('status', 10)->default('pending'); // pending | sent | failed | expired
            $table->string('last_reason', 20)->nullable();
            $table->timestamp('next_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['rule', 'subject_id']);
            $table->index(['status', 'next_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_reminders');
    }
};
