<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3032: العربون يُصدر له سند قبض فقط، والفاتورة الضريبية عند البيع. ومن يلزمه محاسبه بفاتورة دفعة مقدمة (زاتكا 386)
 * يفعّلها من «الضرائب». المستندات الصادرة سابقًا تبقى كما هي، لأنها بُلّغت للهيئة ولا تُحذف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->boolean('prepayment_invoice')->default(false)->after('prices_include_vat');
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropColumn('prepayment_invoice');
        });
    }
};
