<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** شكل تذكرة التحضير لكل فرع (TAS-3704): split = تذكرة لكل قسم، combined = تذكرة واحدة بعناوين الأقسام، وnull = split كما كان */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('kitchen_ticket', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('kitchen_ticket');
        });
    }
};
