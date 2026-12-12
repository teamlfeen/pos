<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * وضع السائح (TAS-2716): البيع للسائح بلا ضريبة القيمة المضافة، إلا ما يُستهلك داخل المملكة.
 * المستثنى يُحدد بالتصنيف أو بالصنف نفسه، والخدمات مستثناة دائمًا. بيانات السائح في invoices.meta.tourist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->boolean('tourist_excluded')->default(false));
        Schema::table('products', fn (Blueprint $t) => $t->boolean('tourist_excluded')->default(false));
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('tourist_excluded'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('tourist_excluded'));
    }
};
