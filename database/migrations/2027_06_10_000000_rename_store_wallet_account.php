<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** اسم حساب المحفظة بلا ذكر المتجر الإلكتروني (طلب حسن 25/12، TAS-3933): المدفوعات الإلكترونية من كل القنوات */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('financial_accounts')->where(['system_key' => 'store_wallet', 'name' => 'محفظة مدفوعات المتجر الإلكتروني'])->update(['name' => 'محفظة المدفوعات الإلكترونية']);
        DB::table('financial_accounts')->where(['system_key' => 'store_card', 'name' => 'مستحقات بوابة الدفع — المتجر الإلكتروني'])->update(['name' => 'مستحقات بوابة الدفع']);
    }

    public function down(): void
    {
        DB::table('financial_accounts')->where(['system_key' => 'store_wallet', 'name' => 'محفظة المدفوعات الإلكترونية'])->update(['name' => 'محفظة مدفوعات المتجر الإلكتروني']);
        DB::table('financial_accounts')->where(['system_key' => 'store_card', 'name' => 'مستحقات بوابة الدفع'])->update(['name' => 'مستحقات بوابة الدفع — المتجر الإلكتروني']);
    }
};
