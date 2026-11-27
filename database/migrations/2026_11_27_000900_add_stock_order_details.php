<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_orders', function (Blueprint $table) {
            $table->string('reason', 30)->nullable()->after('type'); // سبب الإتلاف
            $table->decimal('total_cost', 14, 2)->default(0)->after('items');
            $table->index(['establishment_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_orders', function (Blueprint $table) {
            $table->dropIndex(['establishment_id', 'type', 'created_at']);
            $table->dropColumn(['reason', 'total_cost']);
        });
    }
};
