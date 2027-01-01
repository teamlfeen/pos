<?php

use App\Models\FinancialAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** الحسابات المالية بمعرّف عام (TAS-3371): حساب التحويل في دفعات فواتير الواجهة البرمجية العامة */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('financial_accounts', 'public_id')) {
            Schema::table('financial_accounts', fn (Blueprint $t) => $t->string('public_id', 24)->nullable()->unique());
        }
        DB::table('financial_accounts')->whereNull('public_id')->orderBy('id')->select('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('financial_accounts')->where('id', $row->id)->update(['public_id' => FinancialAccount::newPublicId()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('financial_accounts', function (Blueprint $t) {
            $t->dropUnique(['public_id']);
            $t->dropColumn('public_id');
        });
    }
};
