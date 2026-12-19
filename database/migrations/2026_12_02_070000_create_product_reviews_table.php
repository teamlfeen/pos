<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تقييمات المنتجات (TAS-2843): تقييم واحد لكل سطر في طلب مكتمل من المتجر (مشترٍ موثّق)، على المنتج الأب حين يكون السطر متغيرًا.
 * status: pending بانتظار موافقة التاجر، وpublished منشور، وhidden أخفاه التاجر.
 * products.rating_avg وrating_count ملخص المنشور فقط، تحدّثه ProductReviews::refresh (للبطاقات والفلاتر).
 * online_stores.reviews إعدادات التقييم لكل متجر، وonline_orders.review_requested_at وقت إرسال رسالة طلب التقييم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author', 120);
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->string('photo', 120)->nullable();
            $table->string('status', 12)->default('published');
            $table->string('locale', 2)->default('ar');
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->unique(['online_order_id', 'product_id']); // تقييم واحد لكل منتج في الطلب (والمتغيرات على الأب)
            $table->index(['product_id', 'status', 'created_at']);
            $table->index(['online_store_id', 'status']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->unsignedInteger('rating_count')->default(0);
        });
        Schema::table('online_stores', fn (Blueprint $table) => $table->json('reviews')->nullable());
        Schema::table('online_orders', fn (Blueprint $table) => $table->timestamp('review_requested_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn('review_requested_at'));
        Schema::table('online_stores', fn (Blueprint $table) => $table->dropColumn('reviews'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['rating_avg', 'rating_count']));
        Schema::dropIfExists('product_reviews');
    }
};
