<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** استلام الطلب المسبق في نقطة البيع (TAS-3661): فاتورة الاستلام التي سُلّم بها الطلب وخُصم منها عربونه */
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $t) {
            $t->foreignId('invoice_id')->nullable()->after('delivered_at')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('invoice_id'));
    }
};
