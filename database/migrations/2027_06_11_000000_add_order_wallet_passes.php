<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بطاقة الطلب في المحفظة بدل البيجر (TAS-3936): لطلب نقطة البيع أو لطلب المنيو، وstate آخر حالة وصلت الأجهزة فلا يتكرر الإشعار
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->foreignId('restaurant_order_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('table_request_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->string('state', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('restaurant_order_id');
            $t->dropConstrainedForeignId('table_request_id');
            $t->dropColumn('state');
        });
    }
};
