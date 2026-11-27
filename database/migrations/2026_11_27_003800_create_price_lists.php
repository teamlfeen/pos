<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** قوائم الأسعار (جملة/شركات/VIP) ومجموعات العملاء */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('code', 20)->nullable();
            // النسبة على سعر التجزئة لكل صنف ما له سعر خاص (−10 = خصم 10%، +5 = زيادة)
            $t->decimal('adjust_pct', 7, 3)->default(0);
            $t->decimal('rounding', 8, 2)->nullable(); // تقريب الناتج (0.05، 0.5، 1)
            $t->boolean('with_promotions')->default(false); // هل تجتمع مع العروض الترويجية
            $t->json('branch_ids')->nullable(); // null = كل الفروع
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            // سطر لصنف (أو قالب متغيرات يشمل كل متغيراته) أو لتصنيف كامل بنسبة
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_unit_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->decimal('min_quantity', 12, 3)->default(1); // شريحة الكمية بوحدة السطر
            $t->decimal('price', 12, 2)->nullable();
            $t->decimal('adjust_pct', 7, 3)->nullable();
            $t->timestamps();
            $t->index(['price_list_id', 'product_id']);
        });

        Schema::create('customer_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        Schema::table('parties', function (Blueprint $t) {
            $t->foreignId('customer_group_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
        });
        foreach (['invoices', 'quotations', 'invoice_items', 'quotation_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        foreach (['invoice_items', 'quotation_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->decimal('base_price', 12, 4)->nullable(); // سعر التجزئة قبل القائمة
                $t->decimal('price_list_saving', 12, 2)->default(0); // الكمية × (التجزئة − سعر القائمة)
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'quotation_items', 'invoices', 'quotations', 'parties'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropConstrainedForeignId('price_list_id');
                if ($table === 'parties') {
                    $t->dropConstrainedForeignId('customer_group_id');
                }
                if (str_ends_with($table, '_items')) {
                    $t->dropColumn(['base_price', 'price_list_saving']);
                }
            });
        }
        Schema::dropIfExists('customer_groups');
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
    }
};
