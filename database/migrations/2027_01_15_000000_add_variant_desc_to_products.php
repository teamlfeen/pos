<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** خيارات الشراء في المنيو (TAS-3046): وصف قصير لكل متغير («بوكس 10: عشر قطع مشكلة»)، لا يُورَّث من الأصل */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('variant_desc', 160)->nullable()->after('variant_values');
            $t->string('variant_desc_en', 160)->nullable()->after('variant_desc');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['variant_desc', 'variant_desc_en']));
    }
};
