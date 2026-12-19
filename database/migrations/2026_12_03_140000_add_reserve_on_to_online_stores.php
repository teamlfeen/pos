<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** متى تُحجز كمية طلب المتجر: عند وصوله (order) أو عند قبوله (accept)، والطلب يحفظ هل حجز من وصوله */
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->string('reserve_on', 10)->default('order')->after('stock_source');
        });
        Schema::table('online_orders', function (Blueprint $t) {
            $t->boolean('holds_stock')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $t) => $t->dropColumn('holds_stock'));
        Schema::table('online_stores', fn (Blueprint $t) => $t->dropColumn('reserve_on'));
    }
};
