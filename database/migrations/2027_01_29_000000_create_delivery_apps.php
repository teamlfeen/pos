<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تطبيقات توصيل الأكل (TAS-3065): حساب لكل منصة في كل فرع (هنقرستيشن، جاهز، كيتا، نينجا…) يصل منه الطلب
 * إلى نقطة البيع والمطبخ عبر webhook، مباشرة أو عن طريق مجمِّع (Deliverect)، وربط أصناف المنيو بأصناف المنصة،
 * وطلبات المنصات بحالاتها، والفاتورة على حساب مستحقات المنصة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_channels', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20); // مفتاح من DeliveryChannel::PLATFORMS
            $t->string('connector', 20); // direct | deliverect
            $t->string('store_ref', 80)->nullable(); // رقم المتجر لدى المنصة، أو channelLink في Deliverect
            $t->text('credentials')->nullable(); // مشفرة: المفاتيح وسر التوقيع ورابط الرد
            $t->string('webhook_token', 48)->unique();
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete(); // مستحقات المنصة
            $t->decimal('commission_rate', 5, 2)->default(0);
            $t->boolean('auto_accept')->default(false);
            $t->unsignedSmallInteger('prep_minutes')->default(20);
            $t->boolean('is_active')->default(true);
            $t->timestamp('paused_until')->nullable();
            $t->timestamp('last_order_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->timestamps();
            $t->unique(['branch_id', 'platform']);
        });

        Schema::create('delivery_item_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('external_id', 80);
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'platform', 'external_id']);
        });

        Schema::create('delivery_orders', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('delivery_channel_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('external_id', 80);
            $t->string('display_id', 40);
            $t->string('status', 20)->default('new'); // DeliveryOrder::STATUSES
            $t->string('customer_name', 120)->nullable();
            $t->string('customer_phone', 40)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('notes', 500)->nullable();
            $t->json('items');
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0); // خصم يتحمله المطعم
            $t->decimal('delivery_fee', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->boolean('paid')->default(true); // دفعه الزبون في المنصة
            $t->unsignedSmallInteger('prep_minutes')->nullable();
            $t->timestamp('pickup_at')->nullable();
            $t->foreignId('restaurant_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // من قبله أو رفضه
            $t->string('reason', 200)->nullable(); // سبب الرفض أو الإلغاء
            $t->string('sync_error', 500)->nullable(); // آخر رد خاطئ من المنصة عند إرسال الحالة
            $t->json('payload')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['delivery_channel_id', 'external_id']);
            $t->index(['branch_id', 'status']);
        });

        Schema::table('restaurant_orders', function (Blueprint $t) {
            $t->foreignId('delivery_order_id')->nullable()->after('online_order_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('delivery_order_id');
        });
        Schema::dropIfExists('delivery_orders');
        Schema::dropIfExists('delivery_item_links');
        Schema::dropIfExists('delivery_channels');
    }
};
