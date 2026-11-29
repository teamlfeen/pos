<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// بيانات أمر البيع التجارية: مرجع العميل (رقم أمر الشراء لديه)، وشروط الدفع، والمندوب
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('customer_ref', 60)->nullable()->after('buyer_phone');
            $table->string('payment_terms', 20)->nullable()->after('delivery_address');
            $table->unsignedSmallInteger('payment_days')->nullable()->after('payment_terms');
            $table->decimal('advance_percent', 5, 2)->nullable()->after('payment_days');
            $table->foreignId('salesperson_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salesperson_id');
            $table->dropColumn(['customer_ref', 'payment_terms', 'payment_days', 'advance_percent']);
        });
    }
};
