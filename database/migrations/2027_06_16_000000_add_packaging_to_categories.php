<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3948: ملصق لكل كوب وعلبة في الطلب. نوع تغليف أصناف التصنيف: cup (كوب) أو box (علبة) أو carton (بوكس) أو bag (كيس) أو none (بلا ملصق).
 * null = تلقائي (OrderLabels::autoPack: المشروبات أكواب، والجاهز بلا ملصق، والباقي علب).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->string('packaging', 8)->nullable()->after('skip_kitchen'));
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('packaging'));
    }
};
