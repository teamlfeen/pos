<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// الدفع الإلكتروني في المتجر الإلكتروني (TAS-2771): إعدادات كل متجر، ودفعة الطلب، ومحفظة مدفوعات المنشأة وتسوياتها
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->text('payment_settings')->nullable(); // مشفّر: card / tabby / tamara → mode (platform|own) ومفاتيح الحساب الخاص والحساب المالي
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('cycle', 10)->nullable()->change();
            $table->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 10)->default('hyperpay'); // hyperpay | tabby | tamara
            $table->string('mode', 10)->nullable(); // platform | own (لدفعات المتجر)
            $table->text('redirect_url')->nullable(); // صفحة تابي أو تمارا
            $table->decimal('fee', 12, 2)->default(0); // رسوم المنصة (وضع المنصة)
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->timestamp('refunded_at')->nullable();
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('payment_method', 12)->nullable(); // null = عند الاستلام | card | tabby | tamara
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->string('system_key', 30)->nullable(); // store_wallet = الحساب الوسيط لمدفوعات المتجر عبر المنصة
        });

        Schema::create('store_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('fees', 12, 2)->default(0);
            $table->decimal('refunds', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->string('status', 10)->default('pending'); // pending | paid | cancelled
            $table->string('iban', 34)->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->string('holder', 120)->nullable();
            $table->string('reference', 80)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable(); // مشرف المنصة
            $table->foreignId('account_transfer_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
        });

        Schema::create('store_wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_payout_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // payment | fee | refund | fee_refund
            $table->decimal('amount', 12, 2); // موجب للمنشأة، سالب عليها
            $table->timestamp('available_at')->nullable(); // null = معلّق حتى يكتمل الطلب
            $table->string('description', 160)->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'store_payout_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_wallet_entries');
        Schema::dropIfExists('store_payouts');
        Schema::table('financial_accounts', fn (Blueprint $t) => $t->dropColumn('system_key'));
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_payment_id');
            $table->dropColumn('payment_method');
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_order_id');
            $table->dropColumn(['provider', 'mode', 'redirect_url', 'fee', 'refunded_amount', 'refunded_at']);
        });
        Schema::table('online_stores', fn (Blueprint $t) => $t->dropColumn('payment_settings'));
    }
};
