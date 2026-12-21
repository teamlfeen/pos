<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أجهزة حساب العميل الموحّد (TAS-3761): جهاز لكل دخول، فيراها العميل في «بياناتي» ويزيل أيًّا منها أو يخرج من كلها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_account_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $t->string('public_id', 20)->unique();
            $t->char('token_hash', 64)->unique();
            $t->string('host', 120)->nullable();
            $t->string('user_agent', 250)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_account_id', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_account_devices');
    }
};
