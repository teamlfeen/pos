<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * جلسات API v1 (TAS-3066): جلسة لكل جهاز، والأكسس توكن (personal_access_tokens) مربوط بها وينتهي بعد 60 دقيقة،
 * والرفرش توكن تُحفظ بصمته فقط في api_refresh_tokens. البصمة المستخدمة تبقى لكشف إعادة استخدامها (سرقة).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device_id', 64)->nullable(); // يولّده التطبيق مرة لكل تثبيت
            $t->string('device_name', 100);
            $t->string('platform', 30)->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('expires_at'); // من أول دخول، والتجديد لا يمدّها
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoke_reason', 30)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });
        Schema::create('api_refresh_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_session_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('used_at')->nullable(); // null = الرفرش الساري للجلسة
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('personal_access_tokens', function (Blueprint $t) {
            $t->foreignId('api_session_id')->nullable()->after('tokenable_id')->constrained()->cascadeOnDelete();
        });
        // التوكنات القديمة بلا انتهاء تبقى صالحة فترة انتقالية حتى يتحدث التطبيق
        DB::table('personal_access_tokens')->whereNull('expires_at')->update(['expires_at' => now()->addDays(14)]);
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $t) {
            $t->dropConstrainedForeignId('api_session_id');
        });
        Schema::dropIfExists('api_refresh_tokens');
        Schema::dropIfExists('api_sessions');
    }
};
