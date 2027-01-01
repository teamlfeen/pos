<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طلبات المعرض من صفحاته العامة (TAS-3952): طلب الشراء العام وحجز موعد الصيانة بلا سيارة محددة من المعرض.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_leads', function (Blueprint $t) {
            $t->foreignId('product_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // لا رجوع: قد توجد طلبات بلا سيارة
    }
};
