<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إحالة التاجر (TAS-3951): رابط إحالة لكل منشأة، ومكافأة يختارها التاجر (شهر مجاني أو مبلغ نقدي) عن كل متجر يدفع أول اشتراك.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
            $table->string('referral_reward', 10)->default('month'); // month | cash
        });
        Schema::create('store_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('establishments')->cascadeOnDelete();
            $table->foreignId('referred_id')->unique()->constrained('establishments')->cascadeOnDelete();
            // signed = سجّل ولم يدفع، pending = دفع وما زال في مدة الضمان أو مستحق، granted = أُضيف الشهر، paid = صُرف المبلغ، cancelled = استرد اشتراكه
            $table->string('status', 12)->default('signed');
            $table->string('reward', 10)->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->unsignedTinyInteger('months')->default(0);
            $table->foreignId('subscription_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('earned_at')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('granted_until')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_reference', 100)->nullable();
            $table->string('paid_by', 120)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['referrer_id', 'status']);
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_referrals');
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'referral_reward']);
        });
    }
};
