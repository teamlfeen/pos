<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** رابط كشف الحساب العام للعميل/المورد (/st/{token})، ينشأ عند المشاركة ويُلغى بتغييره */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', fn (Blueprint $t) => $t->string('statement_token', 40)->nullable()->unique()->after('payment_terms_days'));
    }

    public function down(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            $t->dropUnique(['statement_token']);
            $t->dropColumn('statement_token');
        });
    }
};
