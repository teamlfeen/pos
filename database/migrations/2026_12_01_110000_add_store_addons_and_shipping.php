<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * متجر إضافات المتجر الإلكتروني وشركات الشحن (TAS-2741):
 * online_stores.addons = إضافات المتجر المفعّلة (null = الافتراضية)، وown_delivery = التوصيل بمندوب المتجر،
 * وshipping_carriers = شركة شحن لكل متجر ببيانات اعتمادها وسعرها، وأعمدة الشحنة في online_orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->json('addons')->nullable()->after('stock_excluded');
            $table->boolean('own_delivery')->default(true)->after('delivery');
        });

        Schema::create('shipping_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20); // smsa | aramex | spl | jt | test
            $table->string('label', 80)->nullable(); // الاسم الظاهر للعميل (افتراضيًا اسم الشركة)
            $table->text('credentials')->nullable(); // مشفّرة
            $table->boolean('test_mode')->default(true);
            $table->decimal('base_fee', 10, 2)->default(0);
            $table->decimal('base_weight', 8, 2)->default(1); // كجم مشمولة في السعر الأساسي
            $table->decimal('per_kg', 10, 2)->default(0);
            $table->decimal('item_weight', 8, 3)->default(0.5); // وزن تقديري لكل قطعة
            $table->decimal('free_over', 12, 2)->nullable();
            $table->string('eta', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['online_store_id', 'code']);
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('shipping_carrier_id')->nullable()->after('zone_id')->constrained()->nullOnDelete();
            $table->string('carrier_name', 80)->nullable()->after('shipping_carrier_id');
            $table->string('city', 80)->nullable()->after('address');
            $table->decimal('weight', 8, 3)->nullable()->after('city');
            $table->string('awb', 60)->nullable()->after('carrier_name');
            $table->string('shipment_status', 30)->nullable()->after('awb');
            $table->json('shipment_events')->nullable()->after('shipment_status');
            $table->string('label_path')->nullable()->after('shipment_events');
            $table->timestamp('shipped_at')->nullable()->after('label_path');
            $table->timestamp('tracked_at')->nullable()->after('shipped_at');
            $table->index(['shipment_status', 'tracked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropIndex(['shipment_status', 'tracked_at']);
            $table->dropConstrainedForeignId('shipping_carrier_id');
            $table->dropColumn(['carrier_name', 'city', 'weight', 'awb', 'shipment_status', 'shipment_events', 'label_path', 'shipped_at', 'tracked_at']);
        });
        Schema::dropIfExists('shipping_carriers');
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn(['addons', 'own_delivery']);
        });
    }
};
