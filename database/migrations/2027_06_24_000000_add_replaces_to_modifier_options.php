<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // خيار يحل محل خامة في وصفة الصنف (TAS-3963): «حليب الشوفان» بدل الحليب الطازج، فلا تُخصم الخامة الأصلية وتُخصم البديلة بكميتها في الوصفة
    public function up(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->foreignId('replaces_id')->nullable()->after('quantity')->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_id');
        });
    }
};
