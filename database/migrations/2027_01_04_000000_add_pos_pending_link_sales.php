<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رابط الدفع من نقطة البيع لا يُصدر الفاتورة قبل نجاح الدفع (TAS-3017): الطلب محفوظ على الرابط (sale)
 * ويُصدر عند تأكيد الدفعة، وتفاصيل الدفع الإلكتروني على سطر الدفع (meta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->foreignId('cash_register_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
            $table->foreignId('party_id')->nullable()->after('cash_register_id')->constrained()->nullOnDelete();
            $table->json('sale')->nullable();
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('pay_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('approval_code', 30)->nullable(); // رقم الموافقة من البنك (HyperPay resultDetails)
        });
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->json('meta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', fn (Blueprint $table) => $table->dropColumn('meta'));
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pay_request_id');
            $table->dropColumn('approval_code');
        });
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_register_id');
            $table->dropConstrainedForeignId('party_id');
            $table->dropColumn('sale');
        });
    }
};
