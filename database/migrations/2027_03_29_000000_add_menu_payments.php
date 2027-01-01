<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الدفع الإلكتروني في المنيو (TAS-3389): طلب المنيو المدفوع مسبقًا له رابط دفع (pay_requests.table_request_id)،
     * ويبقى «unpaid» لا يصل الكاشير حتى يتأكد الدفع (table_requests.paid_at)، ثم تُصدر فاتورته عند قبوله.
     */
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->foreignId('table_request_id')->nullable()->after('appointment_id')->constrained()->nullOnDelete();
        });
        Schema::table('table_requests', function (Blueprint $table) {
            $table->foreignId('pay_request_id')->nullable()->after('restaurant_order_id')->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable()->after('pay_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('table_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pay_request_id');
            $table->dropColumn('paid_at');
        });
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('table_request_id');
        });
    }
};
