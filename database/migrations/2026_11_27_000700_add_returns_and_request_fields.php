<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سطر المرتجع يشير لسطر الفاتورة الأصلية عشان ما يرجع أكثر من المباع
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('original_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('invoice_request_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
            $table->string('buyer_name')->nullable()->after('invoice_request_id');
            $table->string('buyer_vat_number', 15)->nullable()->after('buyer_name');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->foreignId('original_item_id')->nullable()->constrained('purchase_items')->nullOnDelete();
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('original_purchase_id')->nullable()->after('kind')->constrained('purchases')->nullOnDelete();
            $table->foreignId('cash_register_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_register_id');
            $table->dropConstrainedForeignId('original_purchase_id');
        });
        Schema::table('purchase_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('original_item_id'));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_request_id');
            $table->dropColumn(['buyer_name', 'buyer_vat_number']);
        });
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('original_item_id'));
    }
};
