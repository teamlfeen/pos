<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** أسعار حسن (28/11): 150 شهريًا، و1,500 سنويًا (125 للشهر)، و2,160 لسنتين (90 للشهر). ما عدّله المشرف يبقى كما هو */
return new class extends Migration
{
    public function up(): void
    {
        $row = Plan::singleRow();
        DB::table('plans')->where('code', Plan::SINGLE)->where('price_monthly', 99)->whereIn('price_yearly', [948, 990])
            ->update(['price_monthly' => $row['price_monthly'], 'price_yearly' => $row['price_yearly'], 'price_biennial' => $row['price_biennial']]);
    }

    public function down(): void {}
};
