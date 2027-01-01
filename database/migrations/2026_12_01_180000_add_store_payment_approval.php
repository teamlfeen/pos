<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اعتماد المتجر من المنصة قبل الدفع الإلكتروني بحساب المنصة (TAS-2774):
 * حالة الاعتماد على المتجر، وسجل الطلبات والقرارات.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->string('payments_status', 12)->nullable(); // null | pending | approved | rejected | suspended
            $table->string('payments_reason', 500)->nullable();
            $table->timestamp('payments_requested_at')->nullable();
            $table->timestamp('payments_reviewed_at')->nullable();
            $table->index('payments_status');
        });

        Schema::create('store_payment_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('action', 12); // requested | approved | rejected | suspended
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // التاجر الذي طلب
            $table->unsignedBigInteger('platform_admin_id')->nullable(); // مشرف المنصة الذي قرّر
            $table->timestamp('created_at')->nullable();
            $table->index(['online_store_id', 'id']);
        });

        // المتاجر التي قبلت دفعات عبر حساب المنصة قبل هذا الشرط تبقى معتمدة حتى لا يتوقف الدفع فيها
        $ids = DB::table('online_payments')->where('online_payments.purpose', 'store_order')->where('online_payments.mode', 'platform')->where('online_payments.status', 'paid')
            ->join('online_orders', 'online_orders.id', '=', 'online_payments.online_order_id')->distinct()->pluck('online_orders.online_store_id');
        if ($ids->isNotEmpty()) {
            DB::table('online_stores')->whereIn('id', $ids)->update(['payments_status' => 'approved', 'payments_reviewed_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_payment_reviews');
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropIndex(['payments_status']);
            $table->dropColumn(['payments_status', 'payments_reason', 'payments_requested_at', 'payments_reviewed_at']);
        });
    }
};
