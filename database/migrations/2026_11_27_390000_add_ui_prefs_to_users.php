<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تفضيلات الواجهة لكل مستخدم: الأعمدة المخفية في كل جدول {cols: {products: ["التكلفة", ...]}}
        Schema::table('users', fn (Blueprint $table) => $table->json('ui_prefs')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ui_prefs'));
    }
};
