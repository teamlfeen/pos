<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// تطبيق سطح المكتب لنقطة البيع (TAS-3110): كل نسخة مثبتة تُسجَّل جهازًا برمز ترخيص مرتبط بالمنشأة (يُحفظ مجزّأً فقط)،
// وتتحقق منه دوريًا. إلغاء الاشتراك أو الإبطال اليدوي يملأ revoked_at فتتوقف النسخة وتمسح بياناتها المحلية.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desktop_devices', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('device_uid', 64);
            $t->string('name', 80);
            $t->string('platform', 16);
            $t->string('app_version', 20)->nullable();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason', 30)->nullable();
            $t->string('revoked_by', 120)->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'revoked_at']);
            $t->index(['establishment_id', 'device_uid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('desktop_devices');
    }
};
