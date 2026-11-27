<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مدة السداد للعميل/المورد وتاريخ استحقاق الفواتير الآجلة (لأعمار الذمم والمتأخرات) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', fn (Blueprint $t) => $t->unsignedSmallInteger('payment_terms_days')->nullable()->after('credit_limit'));
        Schema::table('invoices', fn (Blueprint $t) => $t->date('due_date')->nullable()->after('issued_at'));
        Schema::table('purchases', fn (Blueprint $t) => $t->date('due_date')->nullable()->after('purchase_date'));
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('due_date'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('due_date'));
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('payment_terms_days'));
    }
};
