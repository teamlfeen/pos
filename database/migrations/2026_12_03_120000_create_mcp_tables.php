<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ربط المساعدات الذكية عبر MCP (TAS-2839): عملاء OAuth المسجَّلون تلقائيًا (Claude وChatGPT…)
        Schema::create('mcp_clients', function (Blueprint $table) {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name', 120);
            $table->json('redirect_uris');
            $table->timestamps();
        });

        // الربط الذي وافق عليه التاجر: الصلاحيات، وهل تحتاج التعديلات موافقته قبل النشر
        Schema::create('mcp_grants', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->nullable()->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mcp_client_id')->constrained()->cascadeOnDelete();
            $table->json('scopes');
            $table->boolean('needs_approval')->default(false);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // رموز الدخول والتجديد (المحفوظ بصمة الرمز فقط)
        Schema::create('mcp_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mcp_grant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // access | refresh
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // سجل تعديلات المساعد: قبل وبعد، والحالة (applied | pending | undone | rejected)، ويُتراجع عنه
        Schema::create('mcp_changes', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->nullable()->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mcp_grant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool', 60);
            $table->string('summary', 255);
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_changes');
        Schema::dropIfExists('mcp_tokens');
        Schema::dropIfExists('mcp_grants');
        Schema::dropIfExists('mcp_clients');
    }
};
