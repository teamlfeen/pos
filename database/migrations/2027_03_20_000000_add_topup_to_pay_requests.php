<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** شحن الرصيد المدفوع مسبقًا من حساب العميل (TAS-3372): رابط دفع بلا فاتورة غرضه topup، والبطاقة التي شُحنت بعد الدفع */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $t) {
            $t->string('purpose', 12)->nullable()->after('appointment_id');
            $t->foreignId('gift_card_id')->nullable()->after('purpose')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pay_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('gift_card_id');
            $t->dropColumn('purpose');
        });
    }
};
