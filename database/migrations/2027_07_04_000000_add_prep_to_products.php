<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طريقة التحضير في المنيو (TAS-4284): {kind: ready|frozen, minutes, temp}، فتظهر للعميل قصة متحركة بالتسخين أو الخَبز */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('prep')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('prep');
        });
    }
};
