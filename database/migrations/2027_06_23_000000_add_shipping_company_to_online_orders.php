<?php

use App\Shipping\ShipmentSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // شركة الشحن الفعلية لكل بوليصة والمزود الوسيط الذي أصدرها وتكلفته لديه (TAS-3962): الربط السابق «كل شركات الشحن المتاحة»
    // كان يُظهر في السجل اسم الخيار لا الشركة. والشحنات القائمة تُستكمل من اسم الخيار الذي أرجعه المزود (carrier_service)
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('shipping_company', 30)->nullable()->after('carrier_service')->index();
            $table->string('shipping_provider', 10)->nullable()->after('shipping_company')->index();
            $table->decimal('provider_cost', 12, 2)->nullable()->after('shipping_cost');
        });

        $carriers = DB::table('shipping_carriers')->get(['id', 'code', 'settings'])->keyBy('id');
        DB::table('online_orders')->whereNotNull('awb')->whereNotNull('shipping_carrier_id')->orderBy('id')
            ->select(['id', 'shipping_carrier_id', 'carrier_service', 'courier_id', 'shipping_cost'])
            ->chunkById(500, function ($rows) use ($carriers) {
                foreach ($rows as $o) {
                    $c = $carriers[$o->shipping_carrier_id] ?? null;
                    if (! $c) {
                        continue;
                    }
                    [$company, $provider] = ShipmentSource::of($c->code, (array) json_decode((string) $c->settings, true), $o->carrier_service, $o->courier_id);
                    // تكلفة المزود معروفة للربط السابق (shipping_cost هي تكلفته)، وشركات قائمة المنصة سجّلت سعرنا فتبقى فارغة
                    DB::table('online_orders')->where('id', $o->id)->update(['shipping_company' => $company, 'shipping_provider' => $provider,
                        'provider_cost' => $c->code === \App\Shipping\PlatformTorod::CODE ? $o->shipping_cost : null]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropIndex(['shipping_company']);
            $table->dropIndex(['shipping_provider']);
            $table->dropColumn(['shipping_company', 'shipping_provider', 'provider_cost']);
        });
    }
};
