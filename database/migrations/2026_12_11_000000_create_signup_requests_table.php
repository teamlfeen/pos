<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** التسجيل على مراحل (TAS-2919): الطلب يحفظ ما أُدخل وتقدّمه حتى يُنشأ المتجر في الخطوة الأخيرة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_requests', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('locale', 2)->default('ar');
            $table->string('store_name', 120);
            $table->string('store_name_other', 120)->nullable();
            $table->string('owner_name', 120);
            $table->string('email', 190)->index();
            $table->string('phone', 20)->index();
            $table->string('plan', 40)->nullable();
            $table->string('cycle', 20)->nullable();
            $table->string('business_mode', 20)->nullable();
            $table->string('phone_code_hash', 64)->nullable();
            $table->unsignedTinyInteger('phone_attempts')->default(0);
            $table->unsignedTinyInteger('phone_sends')->default(0);
            $table->timestamp('phone_code_sent_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('email_token_hash', 64)->nullable()->unique();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('setup_method', 10)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_requests');
    }
};
