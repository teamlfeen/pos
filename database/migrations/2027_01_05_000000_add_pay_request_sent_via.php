<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * وسيلة إرسال رابط الدفع من نقطة البيع (TAS-3016): واتساب أو رسالة نصية أو رمز QR أو نسخ، ووقت آخر إرسال.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->string('sent_via', 10)->nullable();
            $table->timestamp('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pay_requests', fn (Blueprint $table) => $table->dropColumn(['sent_via', 'sent_at']));
    }
};
