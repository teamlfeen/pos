<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ترحيل شهري لمخصص مكافأة نهاية الخدمة (مدين مصروف المكافأة / دائن 2202) لكل الموظفين
        Schema::create('eos_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7); // Y-m
            $t->decimal('total', 14, 2)->default(0);   // مصروف الشهر
            $t->decimal('opening', 14, 2)->default(0); // خدمة سابقة قبل أول ترحيل للموظف (أرصدة افتتاحية)
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'month']);
        });

        Schema::create('eos_accruals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('eos_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('wage', 12, 2);        // الأجر الفعلي الشهري وقت الترحيل
            $t->decimal('service_years', 8, 3);
            $t->decimal('entitlement', 14, 2); // المكافأة الكاملة المستحقة حتى نهاية الشهر
            $t->decimal('opening', 14, 2)->default(0);
            $t->decimal('amount', 14, 2);      // الفرق المرحّل هذا الشهر (قد يكون سالباً لو نقص الأجر)
            $t->timestamps();
            $t->unique(['eos_run_id', 'employee_id']);
        });

        // المخالصة النهائية عند انتهاء الخدمة: المكافأة + بدل الإجازات − السلف القائمة، وتُصرف من حساب مالي
        Schema::create('eos_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 30);
            $t->date('end_date');
            $t->string('reason', 30);
            $t->unsignedInteger('service_days');
            $t->decimal('wage', 12, 2);
            $t->decimal('full_award', 14, 2);
            $t->decimal('ratio', 6, 4);
            $t->decimal('award', 14, 2);
            $t->decimal('provision', 14, 2);    // رصيد المخصص للموظف وقت التسوية
            $t->decimal('leave_days', 6, 1)->default(0);
            $t->decimal('leave_amount', 14, 2)->default(0);
            $t->decimal('other_dues', 14, 2)->default(0);
            $t->decimal('advance_deduction', 14, 2)->default(0);
            $t->decimal('other_deductions', 14, 2)->default(0);
            $t->decimal('net', 14, 2);
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('paid'); // paid | cancelled
            $t->string('previous_status', 20)->nullable();
            $t->string('notes', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
        });

        Schema::table('employee_advance_recoveries', function (Blueprint $t) {
            $t->foreignId('eos_settlement_id')->nullable()->after('cash_movement_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_advance_recoveries', fn (Blueprint $t) => $t->dropConstrainedForeignId('eos_settlement_id'));
        Schema::dropIfExists('eos_settlements');
        Schema::dropIfExists('eos_accruals');
        Schema::dropIfExists('eos_runs');
    }
};
