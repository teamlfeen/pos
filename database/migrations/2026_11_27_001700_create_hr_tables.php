<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الموارد البشرية: الموظفين ووثائقهم، الإجازات، الحضور والانصراف، مسيرات الرواتب */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // حساب الدخول (للتطبيق والحضور)
            $t->string('code', 20);
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('gender', 10)->default('male');
            $t->string('nationality', 2)->default('SA');
            $t->date('birth_date')->nullable();
            $t->string('marital_status', 20)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('job_title')->nullable();
            $t->string('employment_type', 20)->default('full_time');
            $t->string('status', 20)->default('active');
            $t->date('hire_date');
            $t->date('end_date')->nullable();
            $t->string('end_reason')->nullable();
            // الهوية والإقامة
            $t->string('id_type', 20)->default('national_id');
            $t->string('id_number', 20)->nullable();
            $t->date('id_expiry')->nullable();
            $t->string('profession_on_iqama')->nullable();
            $t->string('passport_number', 20)->nullable();
            $t->date('passport_expiry')->nullable();
            $t->date('work_permit_expiry')->nullable();
            // التأمين الطبي والتأمينات الاجتماعية
            $t->string('insurance_provider')->nullable();
            $t->string('insurance_class', 10)->nullable();
            $t->string('insurance_number', 40)->nullable();
            $t->date('insurance_expiry')->nullable();
            $t->string('gosi_number', 20)->nullable();
            $t->boolean('gosi_registered')->default(true);
            // الراتب والدوام
            $t->decimal('basic_salary', 12, 2)->default(0);
            $t->decimal('housing_allowance', 12, 2)->default(0);
            $t->decimal('transport_allowance', 12, 2)->default(0);
            $t->decimal('other_allowance', 12, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('iban', 34)->nullable();
            $t->unsignedSmallInteger('annual_leave_days')->default(21);
            $t->time('shift_start')->default('09:00');
            $t->time('shift_end')->default('17:00');
            $t->json('weekly_off')->nullable(); // أرقام أيام ISO (5 = الجمعة)
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('employee_leaves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedSmallInteger('days');
            $t->string('status', 20)->default('pending');
            $t->string('reason', 500)->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'starts_on']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->date('date');
            $t->timestamp('check_in_at')->nullable();
            $t->timestamp('check_out_at')->nullable();
            $t->unsignedSmallInteger('late_minutes')->default(0);
            $t->unsignedSmallInteger('early_leave_minutes')->default(0);
            $t->unsignedSmallInteger('worked_minutes')->default(0);
            $t->unsignedSmallInteger('overtime_minutes')->default(0);
            $t->string('source', 10)->default('web'); // web | app | manual
            $t->string('note', 255)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
            $t->index(['establishment_id', 'branch_id', 'date']);
        });

        Schema::create('payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->string('month', 7); // YYYY-MM
            $t->foreignId('branch_id')->nullable()->constrained(); // null = كل الفروع
            $t->string('status', 20)->default('draft'); // draft | approved | paid
            $t->decimal('total_gross', 14, 2)->default(0);
            $t->decimal('total_deductions', 14, 2)->default(0);
            $t->decimal('total_net', 14, 2)->default(0);
            $t->decimal('total_employer_gosi', 14, 2)->default(0);
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
        });

        Schema::create('payroll_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('basic', 12, 2)->default(0);
            $t->decimal('housing', 12, 2)->default(0);
            $t->decimal('transport', 12, 2)->default(0);
            $t->decimal('other_allowance', 12, 2)->default(0);
            $t->unsignedSmallInteger('work_days')->default(0);
            $t->unsignedSmallInteger('present_days')->default(0);
            $t->unsignedSmallInteger('absent_days')->default(0);
            $t->unsignedSmallInteger('unpaid_leave_days')->default(0);
            $t->unsignedInteger('late_minutes')->default(0);
            $t->unsignedInteger('overtime_minutes')->default(0);
            $t->decimal('overtime_amount', 12, 2)->default(0);
            $t->decimal('additions', 12, 2)->default(0);
            $t->string('additions_note')->nullable();
            $t->decimal('absence_deduction', 12, 2)->default(0);
            $t->decimal('late_deduction', 12, 2)->default(0);
            $t->decimal('gosi_employee', 12, 2)->default(0);
            $t->decimal('gosi_employer', 12, 2)->default(0);
            $t->decimal('other_deductions', 12, 2)->default(0);
            $t->string('deductions_note')->nullable();
            $t->decimal('gross', 12, 2)->default(0);
            $t->decimal('net', 12, 2)->default(0);
            $t->timestamps();
            $t->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_items', 'payroll_runs', 'attendances', 'employee_leaves', 'employees'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
