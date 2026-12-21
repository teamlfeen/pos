<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3723: شركات الشحن تحددها المنصة وأسعارها (سعر المنصة = تكلفة الشحنة على التاجر، وسعر البيع المقترح للعميل)،
 * والتاجر يفعّل منها ما يتعامل معه بسعره، وكل منطقة توصيل تختار شركاتها (null = كل شركات المتجر).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // من Carriers::MATCH
            $table->boolean('is_active')->default(false);
            $table->decimal('cost', 10, 2)->default(0); // سعر المنصة للشحنة حتى base_weight كجم
            $table->decimal('cost_per_kg', 10, 2)->default(0);
            $table->decimal('price', 10, 2)->default(0); // سعر البيع المقترح للتاجر
            $table->decimal('price_per_kg', 10, 2)->default(0);
            $table->decimal('base_weight', 8, 2)->default(1);
            $table->string('eta', 40)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::table('online_store_zones', function (Blueprint $table) {
            $table->json('carriers')->nullable(); // رموز شركات الشحن للمنطقة
            $table->boolean('own_delivery')->default(true); // يوصلها مندوب المتجر برسوم المنطقة (لا = شركات الشحن فقط، ورسوم كل شركة من سعرها)
        });
    }

    public function down(): void
    {
        Schema::table('online_store_zones', fn (Blueprint $table) => $table->dropColumn(['carriers', 'own_delivery']));
        Schema::dropIfExists('platform_carriers');
    }
};
