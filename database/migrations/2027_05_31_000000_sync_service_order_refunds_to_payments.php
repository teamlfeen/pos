<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TAS-3147: طلبات الخدمة المستردة يدويًا بمرجع قبل هذا الإصلاح لم تُسجَّل على دفعتها، فبقيت فاتورتها «مدفوعة».
 * يُسجَّل المسترد على الدفعة حتى تظهر الفاتورة «مستردة» ومعها إشعار دائن.
 */
return new class extends Migration
{
    public function up(): void
    {
        $orders = DB::table('service_orders')->where('refund_status', 'refunded')->pluck('updated_at', 'id');
        foreach ($orders as $id => $at) {
            DB::table('online_payments')->where('service_order_id', $id)->where('status', 'paid')
                ->whereColumn('refunded_amount', '<', 'amount')
                ->update(['refunded_amount' => DB::raw('amount'), 'refunded_at' => DB::raw('COALESCE(refunded_at, '.DB::getPdo()->quote((string) $at).')')]);
        }
    }

    public function down(): void
    {
        // بيانات: لا رجوع
    }
};
