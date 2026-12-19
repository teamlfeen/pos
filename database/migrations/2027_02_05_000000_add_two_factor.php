<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * التحقق بخطوتين (TAS-3101): طريقة كل حساب (null = الافتراضي حسب الدور)، وسر تطبيق المصادقة ورموز الاسترداد مشفّرة،
 * والأجهزة الموثوقة 30 يومًا، وسجل الدخول. وجوال مشرف المنصة لرمز الدخول.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'platform_admins'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if ($table === 'platform_admins') {
                    $t->string('phone', 20)->nullable()->after('email');
                }
                $t->string('two_factor', 10)->nullable(); // off | sms | email | totp
                $t->text('two_factor_secret')->nullable();
                $t->text('two_factor_recovery')->nullable();
                $t->timestamp('two_factor_confirmed_at')->nullable();
            });
        }

        Schema::create('trusted_devices', function (Blueprint $t) {
            $t->id();
            $t->string('guard', 20);
            $t->unsignedBigInteger('user_id');
            $t->string('token_hash', 64)->unique();
            $t->string('name', 190)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['guard', 'user_id']);
        });

        Schema::create('login_events', function (Blueprint $t) {
            $t->id();
            $t->string('guard', 20);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('identifier', 190)->nullable();
            $t->string('event', 20); // login | failed | code_failed | code_sent
            $t->string('method', 10)->nullable();
            $t->string('channel', 10)->default('web'); // web | api
            $t->boolean('new_device')->default(false);
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['guard', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('trusted_devices');
        foreach (['users', 'platform_admins'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(array_merge(
                ['two_factor', 'two_factor_secret', 'two_factor_recovery', 'two_factor_confirmed_at'],
                $table === 'platform_admins' ? ['phone'] : [],
            )));
        }
    }
};
