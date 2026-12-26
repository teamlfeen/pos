<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // وقت تحضير الوحدة بالدقائق (TAS-3967): أحد أسس توزيع الرواتب والمصروفات على الأصناف في تقرير ربحية الأصناف
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('prep_minutes', 6, 2)->nullable()->after('material_kind');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('prep_minutes');
        });
    }
};
