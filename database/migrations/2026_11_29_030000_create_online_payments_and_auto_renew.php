<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// الدفع الإلكتروني (HyperPay): سجل المدفوعات، والبطاقات المحفوظة للتجديد التلقائي، وأسعار الإضافات المدفوعة واشتراكاتها
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->text('registration_id'); // مشفّر (رمز البطاقة لدى HyperPay، لا رقمها)
            $table->string('method', 12); // mada | card
            $table->string('brand', 20)->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('expiry_month')->nullable();
            $table->unsignedSmallInteger('expiry_year')->nullable();
            $table->string('holder', 120)->nullable();
            $table->string('initial_transaction_id', 64)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('addon_prices', function (Blueprint $table) {
            $table->id();
            $table->string('addon_key', 40)->unique();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('addon_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('addon_key', 40);
            $table->string('cycle', 10); // monthly | yearly
            $table->decimal('price', 10, 2);
            $table->timestamp('ends_at')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('renew_attempts')->default(0);
            $table->timestamp('next_renew_at')->nullable();
            $table->string('renew_error', 255)->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'addon_key']);
        });

        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 12); // subscription | addon
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('addon_key', 40)->nullable();
            $table->string('cycle', 10);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('SAR');
            $table->string('method', 12); // mada | card | applepay
            $table->boolean('recurring')->default(false); // خصم تلقائي من البطاقة المحفوظة
            $table->boolean('save_card')->default(false);
            $table->string('merchant_reference', 40)->unique();
            $table->string('checkout_id', 64)->nullable()->index();
            $table->string('integrity', 120)->nullable(); // بصمة سكربت الـ widget (SRI)
            $table->string('gateway_id', 64)->nullable()->index();
            $table->string('status', 12)->default('initiated'); // initiated | pending | paid | failed | expired
            $table->string('result_code', 20)->nullable();
            $table->string('result_message', 255)->nullable();
            $table->string('brand', 20)->nullable();
            $table->string('last4', 4)->nullable();
            $table->foreignId('payment_card_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('source', 10)->default('owner'); // owner | renewal
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('auto_renew')->default(false);
            $table->unsignedTinyInteger('renew_attempts')->default(0);
            $table->timestamp('next_renew_at')->nullable();
            $table->string('renew_error', 255)->nullable();
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('online_payment_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', fn (Blueprint $t) => $t->dropColumn('online_payment_id'));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn(['auto_renew', 'renew_attempts', 'next_renew_at', 'renew_error']));
        Schema::dropIfExists('online_payments');
        Schema::dropIfExists('addon_subscriptions');
        Schema::dropIfExists('addon_prices');
        Schema::dropIfExists('payment_cards');
    }
};
