<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الحساب المرتبط بفرع: خاص به (false) أو متاح لكل الفروع (true)
        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->boolean('all_branches')->default(false)->after('branch_id');
        });

        // الحساب غير المرتبط بفرع كان متاحًا للكل: يبقى كذلك
        DB::table('financial_accounts')->whereNull('branch_id')->update(['all_branches' => true]);

        // النقدية خاصة بفرع دائمًا: فرع الصندوق الذي يستخدمها، وإلا أول فرع في المنشأة
        $cash = DB::table('financial_accounts')->whereNull('branch_id')->where('type', 'cash')->whereNull('custodian_id')->get(['id', 'establishment_id']);
        foreach ($cash as $a) {
            $branch = DB::table('cash_registers')->where('cash_account_id', $a->id)->value('branch_id')
                ?? DB::table('branches')->where('establishment_id', $a->establishment_id)->orderBy('id')->value('id');
            if ($branch) {
                DB::table('financial_accounts')->where('id', $a->id)->update(['branch_id' => $branch, 'all_branches' => false]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table) {
            $table->dropColumn('all_branches');
        });
    }
};
