<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فاتورة الدفعة المقدمة (زاتكا 386): العربون الخاضع يصدر له فاتورة ضريبية وقت القبض،
 * والفاتورة النهائية تخصمه بسطر مرجعي (والرد إشعار دائن عليها).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_deposits', function (Blueprint $t) {
            $t->boolean('taxable')->default(false)->after('amount');
            $t->decimal('vat_rate', 5, 2)->default(0)->after('taxable');
            $t->decimal('vat', 14, 2)->default(0)->after('vat_rate');
            $t->foreignId('invoice_id')->nullable()->after('vat')->constrained()->nullOnDelete();
        });
        Schema::table('customer_deposit_uses', function (Blueprint $t) {
            $t->decimal('vat', 14, 2)->default(0)->after('amount');
            $t->foreignId('credit_note_id')->nullable()->after('cash_movement_id')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_deposit_uses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('credit_note_id');
            $t->dropColumn('vat');
        });
        Schema::table('customer_deposits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('invoice_id');
            $t->dropColumn(['taxable', 'vat_rate', 'vat']);
        });
    }
};
