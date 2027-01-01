<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أحجام الصنف (TAS-3404): الحجم متغير بخيار واحد، واسمه بالإنجليزية للمنيو ونقطة البيع بالإنجليزية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('variant_en', 60)->nullable()->after('variant_values');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('variant_en');
        });
    }
};
