<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الاشتراكات المتجددة (TAS-3374): خطة بطاقة الخصم «متجددة»، والعميل يختار التجديد التلقائي لبطاقته.
 * التجديد طلب في المتجر بصنف الخطة يُدفع من الرصيد المدفوع مسبقًا أو برابط دفع، ويمدد البطاقة عند الدفع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_plans', function (Blueprint $t) {
            $t->boolean('renewable')->default(false)->after('members');
        });
        Schema::table('discount_cards', function (Blueprint $t) {
            $t->boolean('auto_renew')->default(false)->after('status');
            $t->foreignId('renewal_order_id')->nullable()->after('online_order_item_id')->constrained('online_orders')->nullOnDelete();
        });
        Schema::table('online_orders', function (Blueprint $t) {
            // مؤشر بلا قيد: discount_cards.renewal_order_id يقيّد الاتجاه الآخر، وقيد من online_orders إلى discount_cards يصنع دورة في ترتيب نسخ القاعدة (invoices قبل invoice_items)
            $t->unsignedBigInteger('renews_discount_card_id')->nullable()->index();
            $t->timestamp('renewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $t) {
            $t->dropIndex(['renews_discount_card_id']);
            $t->dropColumn(['renews_discount_card_id', 'renewed_at']);
        });
        Schema::table('discount_cards', function (Blueprint $t) {
            $t->dropConstrainedForeignId('renewal_order_id');
            $t->dropColumn('auto_renew');
        });
        Schema::table('discount_plans', function (Blueprint $t) {
            $t->dropColumn('renewable');
        });
    }
};
