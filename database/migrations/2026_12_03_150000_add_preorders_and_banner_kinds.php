<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الشراء المسبق (TAS-2878): منتج يُطلب قبل وصوله، بموعد متوقع وطريقة دفع وحد للكمية
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('preorder')->default(false);
            $table->date('preorder_eta')->nullable(); // موعد الوصول المتوقع
            $table->string('preorder_pay', 10)->default('full'); // Preorders::PAY: full | deposit | later
            $table->unsignedTinyInteger('preorder_deposit')->nullable(); // نسبة العربون %
            $table->decimal('preorder_limit', 12, 3)->nullable(); // أقصى كمية تُقبل مسبقًا (null = بلا حد)
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->boolean('preorder')->default(false);
            $table->date('preorder_eta')->nullable();
            $table->decimal('pay_amount', 12, 2)->nullable(); // ما يُدفع إلكترونيًا عند الطلب (العربون)؛ null = الإجمالي
            $table->timestamp('preorder_arrived_at')->nullable(); // وصل المنتج وتحوّل الطلب إلى طلب عادي
        });

        // نوع البنر: عادي، أو مدفوع لمعلن بقيمته، أو إعلان شراء مسبق لمنتج
        Schema::table('store_banners', function (Blueprint $table) {
            $table->string('kind', 10)->default('free'); // StoreBanner::KINDS
            $table->string('advertiser', 80)->nullable();
            $table->decimal('ad_price', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_banners', fn (Blueprint $table) => $table->dropColumn(['kind', 'advertiser', 'ad_price']));
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn(['preorder', 'preorder_eta', 'pay_amount', 'preorder_arrived_at']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['preorder', 'preorder_eta', 'preorder_pay', 'preorder_deposit', 'preorder_limit']));
    }
};
