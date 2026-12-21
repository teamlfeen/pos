<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رصيد الخدمات للمنشأة (TAS-3762): محفظة منفصلة عن مستحقات المبيعات، تُشحن بالبطاقة أو بالتحويل من محفظة المدفوعات أو من المنصة،
 * ويُدفع منها الاشتراك والإضافات والرسائل والخدمات وبوالص الشحن عبر لفين. وسجل حركاتها بنوعها ورصيدها بعد كل حركة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_wallets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('balance', 12, 2)->default(0);
            $t->string('renew_source', 10)->default('wallet'); // wallet | card: طريقة التجديد التلقائي الأساسية
            $t->boolean('use_store_wallet')->default(true); // يكمل النقص من محفظة المدفوعات قبل البطاقة
            $t->decimal('low_alert', 10, 2)->default(50);
            $t->boolean('auto_topup')->default(false);
            $t->decimal('auto_topup_below', 10, 2)->nullable();
            $t->decimal('auto_topup_amount', 10, 2)->nullable();
            $t->timestamp('low_notified_at')->nullable();
            $t->timestamp('auto_topup_at')->nullable();
            $t->string('auto_topup_error', 250)->nullable();
            $t->timestamps();
        });

        Schema::create('service_wallet_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('type', 16); // ServiceWalletEntry::TYPES
            $t->decimal('amount', 12, 2); // موجب = إضافة، سالب = خصم
            $t->decimal('balance_after', 12, 2);
            $t->string('source', 16)->nullable(); // card | applepay | store_wallet | bank | platform
            $t->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('online_order_id')->nullable()->index();
            $t->foreignId('refund_of_id')->nullable()->constrained('service_wallet_entries')->nullOnDelete();
            $t->decimal('refunded', 12, 2)->default(0);
            $t->string('reference', 100)->nullable();
            $t->string('note', 250)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('by_name', 100)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['establishment_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_wallet_entries');
        Schema::dropIfExists('service_wallets');
    }
};
