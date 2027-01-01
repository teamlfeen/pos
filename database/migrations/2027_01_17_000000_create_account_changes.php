<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تغيير بيانات الدخول (TAS-3051): سجل لكل تغيير في البريد والجوال وكلمة المرور والجلسات (من المستخدم أو من المنصة بسبب)،
 * ورموز تأكيد البريد أو الجوال الجديد قبل اعتماده، وتاريخ توثيق الجوال
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('establishment_id')->nullable()->index();
            $table->string('actor', 10); // self | platform
            $table->foreignId('platform_admin_id')->nullable();
            $table->string('change_type', 30); // email | phone | password | name | sessions | password_link | verification
            $table->string('old_value', 190)->nullable();
            $table->string('new_value', 190)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'id']);
        });

        Schema::create('contact_change_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('field', 10); // email | phone
            $table->string('value', 190);
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('sends')->default(1);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'field']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_verified_at'));
        Schema::dropIfExists('contact_change_codes');
        Schema::dropIfExists('account_changes');
    }
};
