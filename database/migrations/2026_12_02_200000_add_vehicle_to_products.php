<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بيانات السيارة (TAS-2931): {condition, values, features, photos} على القالب، وقيم الفئة ومزاياها على المتغير
        Schema::table('products', function (Blueprint $table) {
            $table->json('vehicle')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('vehicle');
        });
    }
};
