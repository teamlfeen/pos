<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('no_discount')->default(false)->after('min_price'); // سعر نهائي: لا يقبل خصم السطر ولا نصيبًا من خصم الفاتورة في نقطة البيع
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('no_discount'));
    }
};
