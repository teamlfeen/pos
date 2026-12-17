<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «نُحضّره ونخزّنه» (TAS-3602): صنف مخزني تصنعه المنشأة بدفعات بوصفة وأوامر إنتاج، فلا مورّد له ولا يُشترى.
 * والمحضَّر عند البيع (made) لا مورّد له ولا يُشترى كذلك، فيُصحَّح القائم منه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('in_house')->default(false)->after('type');
        });
        DB::table('products')->where('type', 'made')->update(['preferred_supplier_id' => null, 'is_purchasable' => false]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('in_house');
        });
    }
};
