<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحة المنتج في المتجر (TAS-2786): ملاحظة العميل على المنتج وزر «أرسل كهدية» يفعّلهما التاجر لكل صنف،
 * وسطر الطلب يحفظ نسخة الخيارات والخدمات الإضافية وملاحظة العميل، والطلب يحفظ بيانات الهدية (المستلم وجواله ورسالته).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('store_note')->default(false)->after('no_discount');
            $table->boolean('store_gift')->default(false)->after('store_note');
        });
        Schema::table('online_order_items', function (Blueprint $table) {
            $table->json('modifiers')->nullable()->after('line_total');
            $table->string('note', 300)->nullable()->after('modifiers');
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->json('gift')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn('gift');
        });
        Schema::table('online_order_items', function (Blueprint $table) {
            $table->dropColumn(['modifiers', 'note']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['store_note', 'store_gift']);
        });
    }
};
