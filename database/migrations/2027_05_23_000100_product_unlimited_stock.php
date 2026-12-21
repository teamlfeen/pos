<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «كمية غير محدودة» للصنف الجاهز (TAS-3771): يُباع ويُشترى بلا رصيد ولا فحص للكمية، كالمنتج الذي يوفّره المورد عند الطلب */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('unlimited_stock')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('unlimited_stock');
        });
    }
};
