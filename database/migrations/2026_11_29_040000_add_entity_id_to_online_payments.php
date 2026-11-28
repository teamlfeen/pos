<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// الـ Entity الذي أُنشئت به صفحة الدفع يُحفظ معها، ويُسأل HyperPay به وحده عن النتيجة (كما في إقامتك):
// لو تغيّر Entity الوسيلة في الإعدادات بعد بدء الدفع لا يرد HyperPay بـ 200.300.404
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('entity_id', 64)->nullable()->after('checkout_id');
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropColumn('entity_id');
        });
    }
};
