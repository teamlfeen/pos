<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // نوع الخامة (TAS-3963): مكوّن يدخل الوصفات والإضافات، وتغليف للوصفات فقط، ومستهلكات تشغيل لا تدخل أيهما. وغير المحدد = مكوّن
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('material_kind', 16)->nullable()->after('storage');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('material_kind');
        });
    }
};
