<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المنتج الموزون: يباع بالكيلو، ورقمه في الميزان (PLU) ينقرا من باركود الميزان
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_weighed')->default(false)->after('unit');
            $table->string('scale_code', 6)->nullable()->after('is_weighed');
            $table->unique(['establishment_id', 'scale_code']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['establishment_id', 'scale_code']);
            $table->dropColumn(['is_weighed', 'scale_code']);
        });
    }
};
