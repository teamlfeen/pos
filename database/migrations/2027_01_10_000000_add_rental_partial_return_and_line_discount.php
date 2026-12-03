<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// نقطة التأجير (TAS-3029): الإرجاع الجزئي (كل سطر يُرجَع بتاريخه وفاتورته ويبقى العقد على الباقي)، وخصم السطر،
// وعنوان التوصيل من عناوين العميل المحفوظة كما في نقطة البيع
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_contract_lines', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0)->after('amount');
            $table->timestamp('returned_at')->nullable()->after('handed_at');
            $table->unsignedBigInteger('return_invoice_id')->nullable()->after('returned_at');
        });
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->unsignedBigInteger('party_address_id')->nullable()->after('delivery_address');
        });
    }

    public function down(): void
    {
        Schema::table('rental_contract_lines', function (Blueprint $table) {
            $table->dropColumn(['discount', 'returned_at', 'return_invoice_id']);
        });
        Schema::table('rental_contracts', function (Blueprint $table) {
            $table->dropColumn('party_address_id');
        });
    }
};
