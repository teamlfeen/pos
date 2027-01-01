<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * شبكة البطاقة في كل دفعة إلكترونية (TAS-3933): BIN البطاقة من ردّ HyperPay، والشبكة (مدى، فيزا، ماستركارد، أمريكان إكسبريس)
 * حتى تحت Apple Pay، فتظهر في المحفظة والفاتورة والتقرير وتُحسب رسوم كل شبكة بنسبتها.
 * الدفعات القديمة: الشبكة من العلامة إن كانت مدى أو فيزا أو ماستركارد، وApple Pay القديم بلا BIN يبقى بلا شبكة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->string('card_bin', 8)->nullable()->after('last4');
            $t->string('card_network', 10)->nullable()->after('card_bin');
        });
        foreach (['MADA' => 'mada', 'VISA' => 'visa', 'MASTER' => 'master', 'AMEX' => 'amex'] as $brand => $network) {
            DB::table('online_payments')->where('provider', 'hyperpay')->where('brand', $brand)->update(['card_network' => $network]);
        }
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $t) {
            $t->dropColumn(['card_bin', 'card_network']);
        });
    }
};
