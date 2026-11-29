<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// تقسيم حساب المطعم: الطلب الواحد قد يُدفع بأكثر من فاتورة، فكل فاتورة تحمل طلبها،
// وpaid = ما دُفع من الطلب بفواتير جزئية وهو ما زال مفتوحًا
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('restaurant_order_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->decimal('paid', 14, 2)->default(0)->after('total');
        });
        DB::table('invoices')->whereIn('id', DB::table('restaurant_orders')->whereNotNull('invoice_id')->select('invoice_id'))
            ->update(['restaurant_order_id' => DB::raw('(SELECT ro.id FROM restaurant_orders ro WHERE ro.invoice_id = invoices.id)')]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('restaurant_order_id');
        });
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropColumn('paid');
        });
    }
};
