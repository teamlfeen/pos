<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // دليل المقاسات (TAS-2872): على قالب المتغيرات = {cols, measure (فهارس أعمدة القياس بالسنتيمتر), rows, note}
        Schema::table('products', function (Blueprint $table) {
            $table->json('size_guide')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('size_guide');
        });
    }
};
