<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * استخدام نماذج الذكاء باشتراك المنصة (TAS-4069): طلب لكل سؤال يجيب عنه مساعد لفين في صندوق الدعم،
 * بمزوده ونموذجه ورموزه وتكلفته، للحد اليومي لكل منشأة ولتقرير الاستخدام في /admin/ai-models.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('purpose', 20)->default('support');
            $t->string('provider', 20);
            $t->string('model', 80);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost', 12, 6)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['establishment_id', 'created_at']);
            $t->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
