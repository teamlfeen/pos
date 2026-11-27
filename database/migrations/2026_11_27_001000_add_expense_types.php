<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->string('expense_type', 30)->nullable()->after('category'); // نوع المصروف/الدخل اليدوي
            $table->index(['establishment_id', 'department_id', 'created_at']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->index(['establishment_id', 'department_id', 'issued_at']));
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropIndex(['establishment_id', 'department_id', 'issued_at']));
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropIndex(['establishment_id', 'department_id', 'created_at']);
            $table->dropColumn('expense_type');
        });
    }
};
