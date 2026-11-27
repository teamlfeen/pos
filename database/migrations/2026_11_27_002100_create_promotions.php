<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // العروض الترويجية: تنطبق تلقائياً في نقطة البيع على كل سطر (أفضل عرض للسطر، بدون تراكم)
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 20); // percent | amount | fixed_price | bxgy
            $table->decimal('value', 14, 2)->default(0); // النسبة، أو المبلغ لكل وحدة، أو السعر الثابت للوحدة
            $table->unsignedInteger('buy_qty')->nullable(); // اشترِ X
            $table->unsignedInteger('get_qty')->nullable(); // واحصل على Y
            $table->decimal('get_percent', 5, 2)->default(100); // 100 = مجاناً
            $table->decimal('min_qty', 12, 3)->nullable(); // أقل كمية بالوحدة الأساسية
            $table->string('scope', 20)->default('products'); // all | categories | products
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->json('branch_ids')->nullable(); // null = كل الفروع
            $table->json('weekdays')->nullable(); // 0=الأحد … 6=السبت، null = كل الأيام
            $table->time('time_from')->nullable();
            $table->time('time_to')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->string('promotion_name')->nullable();
            $table->decimal('promotion_discount', 14, 2)->default(0); // جزء من discount
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['promotion_name', 'promotion_discount']);
        });
        Schema::dropIfExists('promotions');
    }
};
