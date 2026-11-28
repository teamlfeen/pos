<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الدفع كل سنتين، وكلما طالت المدة قلّ سعر الشهر (طلب حسن 28/11): 99 شهريًا، و79 للشهر سنويًا، و69 للشهر لسنتين.
 * 0 = المدة غير معروضة لهذه الباقة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->decimal('price_biennial', 10, 2)->default(0)->after('price_yearly');
        });
        // الاشتراك الواحد بأسعاره الأولى (99/990) يأخذ الأسعار المتدرجة، وما عدّله المشرف يبقى كما هو
        $row = Plan::singleRow();
        // (990 = السعر الأول، و948 = قاعدة جديدة أنشأ فيها مايقريشن المنصة الاشتراك قبل وجود عمود السنتين)
        DB::table('plans')->where('code', Plan::SINGLE)->where('price_biennial', 0)->whereIn('price_yearly', [990, $row['price_yearly']])
            ->update(['price_yearly' => $row['price_yearly'], 'price_biennial' => $row['price_biennial']]);
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('price_biennial'));
    }
};
