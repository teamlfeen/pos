<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * التحقق اليدوي من الآيبان (TAS-3629): كل محاولة تحقق آلي للتاجر تُسجَّل، وبعد فشلين للآيبان نفسه في المنشأة
 * يُفتح طلب في لوحة المنصة (pending → approved | rejected) فيه سبب كل محاولة، ويُسجَّل القرار ومن اتخذه ومتى.
 * المحاولات الفاشلة بلا iban_manual_review_id هي المفتوحة التي تُعد للطلب القادم، والرفض يُبقيها على طلبه فتبدأ دورة جديدة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iban_manual_reviews', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 20)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('iban', 34);
            $t->string('holder', 150);
            $t->string('bank_name', 100)->nullable();
            $t->string('identity', 20)->nullable();
            $t->string('status', 10)->default('pending');
            $t->string('reason', 300)->nullable();
            $t->unsignedBigInteger('decided_by')->nullable(); // platform_admins.id
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['establishment_id', 'iban']);
        });

        Schema::create('iban_verification_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('iban_manual_review_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('iban', 34);
            $t->string('identity', 20)->nullable();
            $t->string('status', 12);
            $t->string('note', 200)->nullable();
            $t->string('verify_name', 150)->nullable();
            $t->string('verify_bank', 100)->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'iban', 'iban_manual_review_id'], 'iban_attempts_open_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iban_verification_attempts');
        Schema::dropIfExists('iban_manual_reviews');
    }
};
