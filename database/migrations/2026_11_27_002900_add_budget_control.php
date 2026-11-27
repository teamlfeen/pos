<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // رقابة الموازنة على المصروفات: none بدون، warn تنبيه، block منع (إلا لمن عنده صلاحية المحاسبة مع تأكيد)
        Schema::table('budgets', function (Blueprint $t) {
            $t->string('control', 10)->default('warn')->after('status');
            $t->decimal('tolerance_pct', 5, 2)->default(0)->after('control');
        });
        // تسجيل مصروف رغم تجاوز الموازنة: من أكّد وكم كان التجاوز
        Schema::table('cash_movements', function (Blueprint $t) {
            $t->decimal('budget_overrun', 14, 2)->nullable();
            $t->foreignId('budget_override_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('budget_override_by');
            $t->dropColumn('budget_overrun');
        });
        Schema::table('budgets', fn (Blueprint $t) => $t->dropColumn(['control', 'tolerance_pct']));
    }
};
