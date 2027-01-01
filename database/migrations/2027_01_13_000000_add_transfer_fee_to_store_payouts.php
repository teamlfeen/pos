<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** رسوم تحويل التسوية حسب المبلغ وضريبتها، ودورة التسوية التي أُنشئت بها (TAS-3012) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_payouts', function (Blueprint $table) {
            $table->decimal('transfer_fee', 12, 2)->default(0)->after('shipping');
            $table->decimal('transfer_vat', 12, 2)->default(0)->after('transfer_fee');
            $table->string('platform_vat_number', 20)->nullable()->after('transfer_vat');
            $table->string('cycle', 10)->nullable()->after('platform_vat_number');
        });
    }

    public function down(): void
    {
        Schema::table('store_payouts', fn (Blueprint $t) => $t->dropColumn(['transfer_fee', 'transfer_vat', 'platform_vat_number', 'cycle']));
    }
};
