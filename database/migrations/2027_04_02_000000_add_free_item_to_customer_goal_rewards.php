<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// مكافأة «صنف مجاني» لبطاقة الزيارات وأهداف الشراء (TAS-3407): تبقى معلّقة حتى يستبدلها العميل في نقطة البيع بسطر مجاني
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->foreignId('product_id')->nullable()->after('gift_card_id')->constrained()->nullOnDelete();
            $t->decimal('quantity', 12, 3)->default(0)->after('product_id');
            $t->foreignId('redeemed_invoice_id')->nullable()->after('invoice_id')->constrained('invoices')->nullOnDelete();
            $t->timestamp('redeemed_at')->nullable()->after('redeemed_invoice_id');
            $t->timestamp('cancelled_at')->nullable()->after('redeemed_at'); // أُلغيت بإرجاع الفاتورة التي استحقتها
        });
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->foreignId('customer_goal_reward_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('customer_goal_reward_id');
        });
        Schema::table('customer_goal_rewards', function (Blueprint $t) {
            $t->dropConstrainedForeignId('redeemed_invoice_id');
            $t->dropConstrainedForeignId('product_id');
            $t->dropColumn(['quantity', 'redeemed_at', 'cancelled_at']);
        });
    }
};
