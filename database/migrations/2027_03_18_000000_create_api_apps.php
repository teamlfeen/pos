<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OAuth للتطبيقات الخارجية (TAS-3371، المرحلة 5).
 * api_apps: تطبيق يسجّله مطوّر من منشأته (client_id، والسر ببصمته فقط، وروابط الرجوع، وأقصى النطاقات).
 * ربط التطبيق بمنشأة تاجر = مفتاح في api_keys بـ api_app_id ونطاقات الموافقة، فتسري عليه الحدود والسجل وidempotency كأي مفتاح.
 * api_app_tokens: رموز الوصول (ساعة) والتجديد (90 يومًا، تُدوَّر) لكل ربط، ببصمتها فقط.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_apps', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete(); // منشأة المطوّر
            $table->string('name', 100);
            $table->string('description', 300)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('client_id', 40)->unique();
            $table->char('secret_hash', 64);
            $table->string('secret_hint', 24);
            $table->json('redirect_uris');
            $table->json('scopes');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('api_keys', function (Blueprint $table) {
            $table->foreignId('api_app_id')->nullable()->after('establishment_id')->constrained()->nullOnDelete();
        });

        // نقطة Webhooks أنشأها مفتاح أو تطبيق عبر الواجهة البرمجية: تُحذف مع إلغاء ربط التطبيق
        Schema::table('api_webhooks', function (Blueprint $table) {
            $table->foreignId('api_key_id')->nullable()->after('establishment_id')->constrained()->nullOnDelete();
        });

        Schema::create('api_app_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // access | refresh
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['api_key_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_app_tokens');
        Schema::table('api_webhooks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('api_key_id');
        });
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropConstrainedForeignId('api_app_id');
        });
        Schema::dropIfExists('api_apps');
    }
};
