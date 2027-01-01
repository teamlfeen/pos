<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تذكيرات التاجر التي يسجلها المساعد الذكي ويعرضها في ملخص اليوم (TAS-3627).
 * priority: high | medium | low، وdone_at = أُنجز، وmcp_grant_id = الربط الذي أنشأه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_reminders', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 20)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mcp_grant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 160);
            $t->text('notes')->nullable();
            $t->dateTime('due_at')->nullable();
            $t->string('priority', 6)->default('medium');
            $t->dateTime('done_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'done_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_reminders');
    }
};
