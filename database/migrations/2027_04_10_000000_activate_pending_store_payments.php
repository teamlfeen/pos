<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الدفع بحساب المنصة يعمل فور اكتمال البيانات (TAS-3500): طلبات الاعتماد المعلقة من قبل لم تعد انتظارًا،
 * فتصير بلا حالة وتعمل تلقائيًا (active) عند أول فحص إن اكتملت بيانات المنشأة. «pending» بعدها لطلب إعادة التشغيل بعد إيقاف فقط.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('store_payment_reviews')->whereIn('action', ['rejected', 'suspended'])->distinct()->pluck('online_store_id');
        DB::table('online_stores')->where('payments_status', 'pending')->whereNotIn('id', $ids)->update(['payments_status' => null]);
    }

    public function down(): void
    {
        DB::table('online_stores')->where('payments_status', 'active')->update(['payments_status' => 'pending']);
    }
};
