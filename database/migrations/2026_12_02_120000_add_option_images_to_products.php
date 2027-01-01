<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // صور حسب قيمة الخيار (TAS-2871): على قالب المتغيرات = {option: اسم الخيار، values: {القيمة: [مسارات]}}
        Schema::table('products', function (Blueprint $table) {
            $table->json('option_images')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('option_images');
        });
    }
};
