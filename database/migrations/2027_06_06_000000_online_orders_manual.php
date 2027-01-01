<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الطلب اليدوي في طلبات المتجر (TAS-3924): الموظف الذي أدخله، وما دفعه العميل مقدمًا عند الطلب
 * (عربون العميل بطرق الدفع المتعددة، ويُخصم من فاتورة الطلب عند التسليم)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('processed_by')->constrained('users')->nullOnDelete();
            $table->decimal('deposit_paid', 12, 2)->default(0)->after('balance_used');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('deposit_paid');
        });
    }
};
