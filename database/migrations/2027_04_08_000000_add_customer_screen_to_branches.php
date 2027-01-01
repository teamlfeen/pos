<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// تصميم شاشة العميل الخاص بالفرع (TAS-3478)، وnull = يتبع تصميم المنشأة في establishments.settings.customer_screen
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('customer_screen')->nullable()->after('menu_design');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('customer_screen');
        });
    }
};
