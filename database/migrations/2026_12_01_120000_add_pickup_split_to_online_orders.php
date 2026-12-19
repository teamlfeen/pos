<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** وافق العميل على تجهيز طلب الاستلام من أكثر من فرع (فرع الاستلام لا يغطيه وحده) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->boolean('pickup_split')->default(false)->after('fulfilment');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn('pickup_split');
        });
    }
};
