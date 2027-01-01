<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مصدر مخزون المتجر الإلكتروني (TAS-2745): موقع واحد، أو كل مواقع فرعه، أو كل الفروع */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->string('stock_source', 20)->default('location')->after('location_id');
            $table->json('stock_excluded')->nullable()->after('stock_source'); // مواقع مستثناة من المصدر (مثل مستودع المرتجعات)
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn(['stock_source', 'stock_excluded']);
        });
    }
};
