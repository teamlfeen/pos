<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// فهارس لاستعلامات لوحة التحكم وقائمة الفواتير: حركات النقد بالفرع والفترة، والفواتير بالمنشأة مرتبة بتاريخ الإصدار
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->index(['branch_id', 'created_at']));
        Schema::table('invoices', fn (Blueprint $t) => $t->index(['establishment_id', 'issued_at']));
    }

    public function down(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->dropIndex(['branch_id', 'created_at']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropIndex(['establishment_id', 'issued_at']));
    }
};
