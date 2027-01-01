<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * السلة المتروكة (TAS-2754): سلة العميل المسجّل في المتجر تُحفظ في الخادم مع آخر نشاط، وتُعدّ متروكة بعد مدة يحددها التاجر.
 * السلة المفتوحة لكل عميل في كل متجر: online_order_id فارغ. وعند الطلب تُعلَّم مستعادة إن كانت متروكة، وإلا تُحذف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->string('token', 32)->unique();
            // أسطر السلة كما يرسلها المتجر [{product_id, quantity, key, modifiers, note, label, plus}] ونسخة مسعّرة للعرض
            $table->json('items');
            $table->json('lines')->nullable();
            $table->decimal('item_count', 12, 3)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('locale', 5)->default('ar');
            $table->timestamp('last_activity_at');
            $table->timestamp('abandoned_at')->nullable();
            $table->unsignedTinyInteger('reminders')->default(0);
            $table->timestamp('last_reminded_at')->nullable();
            $table->string('last_reminder_via', 12)->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('recovered_at')->nullable();
            $table->decimal('recovered_total', 12, 2)->nullable();
            $table->timestamps();
            $table->index(['online_store_id', 'party_id', 'online_order_id']);
            $table->index(['abandoned_at', 'online_order_id']);
        });

        Schema::table('online_stores', function (Blueprint $table) {
            // {delay: دقائق حتى تُعدّ متروكة, auto: 0|1|2 تذكير تلقائي, second: ساعات بين التذكيرين, code: كود خصم في التذكير}
            $table->json('cart_recovery')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', fn (Blueprint $table) => $table->dropColumn('cart_recovery'));
        Schema::dropIfExists('store_carts');
    }
};
