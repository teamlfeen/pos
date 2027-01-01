<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة التأجير بشكل نقطة البيع (TAS-3004): وحدات مدة يعرّفها التاجر لكل معدة، والاستلام لكل سطر (الآن، لاحقًا، توصيل،
 * أو من موقع آخر) وموعد تسليمه، وفاتورة الإيجار التي تصدر مع العقد وما فُوتر من كل سطر.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_items', function (Blueprint $table) {
            $table->json('custom_rates')->nullable(); // [{key, name, name_en, hours, price}]
        });
        Schema::table('rental_contract_lines', function (Blueprint $table) {
            $table->string('fulfilment', 10)->nullable(); // null = يستلمها الآن، later، delivery
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('handed_at')->nullable();
            $table->decimal('invoiced', 12, 2)->default(0);
        });
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->foreignId('rent_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rent_invoice_id');
        });
        Schema::table('rental_contract_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
            $table->dropColumn(['fulfilment', 'handed_at', 'invoiced']);
        });
        Schema::table('rental_items', function (Blueprint $table) {
            $table->dropColumn('custom_rates');
        });
    }
};
