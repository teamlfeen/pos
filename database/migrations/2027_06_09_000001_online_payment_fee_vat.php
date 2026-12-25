<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ضريبة رسوم المنصة في كل دفعة (TAS-3933): fee يبقى المخصوم كاملًا، وfee_vat جزء الضريبة منه
 * إن كانت المنصة تضيف الضريبة إلى الرسوم، فتظهر المحفظة «الرسوم + الضريبة» كما في كشف البنك.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->decimal('fee_vat', 12, 2)->default(0)->after('fee');
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->dropColumn('fee_vat');
        });
    }
};
