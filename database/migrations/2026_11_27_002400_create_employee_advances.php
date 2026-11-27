<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سلف الموظفين: تُصرف من حساب مالي (مدين 1140) وتُسترد أقساطاً من الرواتب أو نقداً
        Schema::create('employee_advances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 30);
            $t->date('issued_on');
            $t->decimal('amount', 14, 2);
            $t->unsignedSmallInteger('installments')->default(1);
            $t->decimal('installment_amount', 14, 2);
            $t->string('start_month', 7); // أول شهر يُستقطع فيه (Y-m)
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('active'); // active | settled | cancelled
            $t->string('reason', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->index(['employee_id', 'status']);
        });

        Schema::create('employee_advance_recoveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_advance_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payroll_item_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20); // payroll | cash
            $t->decimal('amount', 14, 2);
            $t->date('recovered_on');
            $t->timestamps();
        });

        Schema::table('payroll_items', function (Blueprint $t) {
            $t->decimal('advance_deduction', 12, 2)->default(0)->after('other_deductions');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', fn (Blueprint $t) => $t->dropColumn('advance_deduction'));
        Schema::dropIfExists('employee_advance_recoveries');
        Schema::dropIfExists('employee_advances');
    }
};
