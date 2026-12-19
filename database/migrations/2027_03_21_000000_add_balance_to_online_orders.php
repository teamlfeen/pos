<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الدفع من الرصيد المدفوع مسبقًا عند الطلب في المتجر (TAS-3372): البطاقة والمبلغ المحجوز منها، ويُخصم بقيده عند الفوترة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $t) {
            $t->foreignId('gift_card_id')->nullable()->after('pay_amount')->constrained()->nullOnDelete();
            $t->decimal('balance_used', 12, 2)->default(0)->after('gift_card_id');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('gift_card_id');
            $t->dropColumn('balance_used');
        });
    }
};
