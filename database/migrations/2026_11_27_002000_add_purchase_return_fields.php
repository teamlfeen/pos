<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مردود المشتريات: السبب وطريقة التسوية مع المورد (خصم من رصيده، أو استرداد نقد/تحويل)
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('return_reason', 20)->nullable()->after('original_purchase_id');
            $table->string('refund_method', 20)->nullable()->after('return_reason'); // credit | cash | transfer
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn(['return_reason', 'refund_method']));
    }
};
