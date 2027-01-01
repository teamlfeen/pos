<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** شرائح خصم الكمية (TAS-3953): [{min, percent}] لعرض qty_tiers، فكلما زاد عدد الوحدات زاد الخصم */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->json('tiers')->nullable()->after('max_discount');
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('tiers');
        });
    }
};
