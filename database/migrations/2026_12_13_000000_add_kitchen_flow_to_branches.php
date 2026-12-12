<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طريقة وصول الطلب إلى المطبخ لكل فرع (TAS-2969): single | manual | printer | screen، وnull = screen كما كان */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('kitchen_flow', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('kitchen_flow');
        });
    }
};
