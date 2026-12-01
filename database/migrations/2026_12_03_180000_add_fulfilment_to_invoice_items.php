<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// طريقة الاستلام لكل سطر (TAS-2903): null = استلام الآن، later = استلام لاحقًا، delivery = توصيل.
// وطرق الاستلام المتاحة للصنف (null = كلها)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('fulfilment', 16)->nullable()->after('location_id');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->json('fulfilments')->nullable()->after('storage_public');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('fulfilments'));
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn('fulfilment'));
    }
};
