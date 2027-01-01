<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الواجهة البرمجية العامة (TAS-3371، المرحلة 1): مفاتيح المنشأة بنطاقات وحدود، وسجل الطلبات، ومفاتيح منع التكرار (Idempotency-Key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('mode', 8)->default('live'); // live | test (بيئة التجربة في المرحلة 6)
            $table->char('key_hash', 64)->unique(); // sha256 فقط، والمفتاح يُعرض مرة واحدة
            $table->string('key_hint', 24);
            $table->json('scopes');
            $table->unsignedSmallInteger('rate_limit')->default(120); // طلب في الدقيقة
            $table->json('allowed_ips')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rotated_from_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'revoked_at']);
        });

        Schema::create('api_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_id', 32)->index();
            $table->string('method', 8);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('ip', 45)->nullable();
            $table->string('error_code', 60)->nullable();
            $table->string('idempotency_key', 255)->nullable();
            $table->boolean('replayed')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'id']);
            $table->index(['api_key_id', 'id']);
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 255);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable(); // فارغ = الطلب الأول ما زال يُنفَّذ
            $table->longText('body')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['api_key_id', 'idempotency_key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
        Schema::dropIfExists('api_requests');
        Schema::dropIfExists('api_keys');
    }
};
