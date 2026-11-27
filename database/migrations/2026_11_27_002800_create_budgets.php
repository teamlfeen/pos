<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الموازنة التقديرية لسنة: لكل مركز تكلفة (قسم أو فرع) ولكل حساب إيراد/مصروف مبلغ لكل شهر
        Schema::create('budgets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->string('scope', 20); // department | branch
            $t->string('name', 120);
            $t->string('status', 20)->default('draft'); // draft | approved
            $t->string('notes', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'year', 'scope']);
        });

        Schema::create('budget_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ledger_account_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('center_id')->nullable(); // department_id أو branch_id حسب نطاق الموازنة (null = غير موزّع)
            $t->unsignedTinyInteger('month'); // 1..12
            $t->decimal('amount', 14, 2);
            $t->unique(['budget_id', 'ledger_account_id', 'center_id', 'month'], 'budget_cell');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
    }
};
