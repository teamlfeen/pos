<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks الصادرة (TAS-3371، المرحلة 3): نقاط استقبال المنشأة بالأحداث المشتركة فيها وسرّ التوقيع،
 * وسجل الأحداث (30 يومًا)، ومحاولات الإرسال لكل نقطة بإعادة المحاولة التصاعدية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->string('description', 150)->nullable();
            $table->json('events');
            $table->text('secret'); // مشفّر بمفتاح التطبيق، ويُعرض لصاحب الصلاحية
            $table->boolean('is_active')->default(true);
            $table->string('disabled_reason', 20)->nullable(); // manual | failing
            $table->timestamp('failing_since')->nullable(); // أول فشل في سلسلة الفشل الحالية
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'is_active']);
        });

        Schema::create('api_events', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->json('data');
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'type', 'id']);
            $table->index('created_at');
        });

        Schema::create('api_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('api_webhook_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_event_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('pending'); // pending | succeeded | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable(); // أول 1000 حرف
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 255)->nullable();
            $table->boolean('manual')->default(false); // إعادة إرسال يدوية
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
            $table->index(['api_webhook_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_webhook_deliveries');
        Schema::dropIfExists('api_events');
        Schema::dropIfExists('api_webhooks');
    }
};
