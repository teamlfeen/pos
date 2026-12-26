<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مفاتيح المرور (TAS-3783، WebAuthn): لمستخدمي المتاجر (user_passkeys) ولعملاء المتجر الإلكتروني (customer_passkeys).
 * المفتاح مربوط بالنطاق الذي سُجّل عليه (rp_id)، ومفتاح العميل بالمتجر ومنشأته أيضًا فلا يدخل به متجرًا آخر ولو في المنشأة نفسها.
 * credential_hash = sha256 لمعرّف المفتاح الخام: فريد لكل نطاق (المعرّف نفسه قد يطول عن حد الفهرس).
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = function (Blueprint $t) {
            $t->string('public_id', 20)->unique();
            $t->string('name', 80);
            $t->string('rp_id', 190);
            $t->text('credential_id');
            $t->char('credential_hash', 64);
            $t->text('public_key');
            $t->smallInteger('alg');
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->json('transports')->nullable();
            $t->string('aaguid', 36)->nullable();
            $t->boolean('user_verified')->default(false);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('flagged_at')->nullable(); // عدّاد توقيع لم يتقدّم: نسخة مستنسخة محتملة، فيُرفض المفتاح
            $t->timestamps();
            $t->unique(['rp_id', 'credential_hash']);
        };

        Schema::create('user_passkeys', function (Blueprint $t) use ($columns) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $columns($t);
        });

        Schema::create('customer_passkeys', function (Blueprint $t) use ($columns) {
            $t->id();
            $t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $columns($t);
            $t->index(['customer_account_id', 'online_store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_passkeys');
        Schema::dropIfExists('user_passkeys');
    }
};
