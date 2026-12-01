<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ظروف تخزين الصنف المخزني (TAS-2887): null = عادي، وتُفلتر بها الأصناف والجرد
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('storage', 20)->nullable()->after('track_serials');
            $table->boolean('storage_public')->default(false)->after('storage');
            $table->index(['establishment_id', 'storage']);
        });
        Schema::table('stock_counts', function (Blueprint $table) {
            $table->string('storage', 20)->nullable()->after('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_counts', fn (Blueprint $table) => $table->dropColumn('storage'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['establishment_id', 'storage']);
            $table->dropColumn(['storage', 'storage_public']);
        });
    }
};
