<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// معاينة الأسعار للعملاء (TAS-2902): أجهزة في المعرض أو السوبرماركت مربوطة بفرع، يمسح عليها العميل الباركود فيرى السعر والعرض والتوفر.
// الربط برمز من 6 أرقام أو رابط QR صالح 15 دقيقة، ثم يحمل الجهاز secret في رابط شاشته.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_checkers', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('pair_code', 6)->nullable();
            $t->string('pair_token', 40)->nullable()->unique();
            $t->timestamp('pair_expires_at')->nullable();
            $t->string('secret', 48)->nullable()->unique();
            $t->timestamp('paired_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('user_agent', 200)->nullable();
            $t->unsignedInteger('scans')->default(0);
            $t->timestamps();
            $t->index(['pair_code', 'pair_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_checkers');
    }
};
