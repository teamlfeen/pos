<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تسوية نقاط لفين (TAS-3375، المرحلة 3): رقم للتسوية، والحساب المالي للمتجر الذي سُجّل عليه الدفع
 * (يُقيَّد عليه صافي التسوية مقابل «حساب نقاط لفين» 2113 في دفتر المتجر).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lfeen_settlements', function (Blueprint $t) {
            $t->string('number', 32)->nullable()->unique();
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lfeen_settlements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('financial_account_id');
            $t->dropUnique(['number']);
            $t->dropColumn('number');
        });
    }
};
