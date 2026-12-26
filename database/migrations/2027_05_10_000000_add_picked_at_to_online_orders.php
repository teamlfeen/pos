<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-4592: الطلب المشحون «بانتظار استلام شركة الشحن» من إصدار البوليصة حتى أول تحديث من الشركة بعدها، ثم «مع شركة الشحن» من picked_at.
 * الشحنات القائمة التي تجاوزت «أُنشئت البوليصة» تأخذ وقت آخر تتبع لها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->timestamp('picked_at')->nullable()->after('shipped_at');
        });
        DB::table('online_orders')->whereNotNull('awb')->whereNotNull('shipment_status')->where('shipment_status', '!=', 'created')
            ->update(['picked_at' => DB::raw('COALESCE(tracked_at, shipped_at)')]);
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn('picked_at'));
    }
};
