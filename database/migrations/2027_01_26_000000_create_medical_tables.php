<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المجمعات الطبية والتأمين (TAS-2979): العيادات، والأطباء (مقدمو المواعيد بتخصص ورسوم)، وملف المريض ومرفقاته،
 * والزيارات وبنودها، وشركات التأمين وفئاتها ووثائق المرضى، والموافقات المسبقة، والمطالبات وبنودها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_clinics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('specialty', 40)->nullable(); // مفتاح من Medical::SPECIALTIES
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::table('appointment_providers', function (Blueprint $t) {
            $t->foreignId('medical_clinic_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
            $t->string('specialty', 40)->nullable()->after('title_en');
            $t->string('license_no', 30)->nullable()->after('specialty'); // رقم تصنيف الهيئة السعودية للتخصصات الصحية
            $t->decimal('consult_fee', 10, 2)->nullable()->after('license_no');
            $t->decimal('followup_fee', 10, 2)->nullable()->after('consult_fee');
            $t->unsignedSmallInteger('followup_days')->nullable()->after('followup_fee'); // المتابعة بسعرها خلال هذه المدة من آخر كشف
        });

        Schema::create('patient_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->unique()->constrained('parties')->cascadeOnDelete();
            $t->string('file_no', 20); // رقم الملف الطبي MRN
            $t->string('id_type', 10)->nullable(); // national | iqama | passport | border
            $t->string('nationality', 60)->nullable();
            $t->string('blood_type', 3)->nullable();
            $t->string('allergies', 500)->nullable();
            $t->string('chronic', 500)->nullable();
            $t->string('medications', 500)->nullable();
            $t->string('notes', 1000)->nullable();
            $t->string('emergency_name', 120)->nullable();
            $t->string('emergency_phone', 20)->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'file_no']);
        });

        Schema::create('insurance_companies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained('parties'); // حساب الشركة المدين (ذممها وكشف حسابها)
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('payer_code', 30)->nullable(); // رمز الدافع في نفيس
            $t->string('tpa', 120)->nullable(); // شركة إدارة المطالبات
            $t->unsignedSmallInteger('claim_days')->default(30); // مهلة رفع المطالبة من تاريخ الخدمة
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('insurance_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('insurance_company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60); // فئة البطاقة: VIP، A، B، C…
            $t->string('network', 60)->nullable();
            $t->decimal('copay_percent', 5, 2)->default(0); // نسبة التحمل
            $t->decimal('copay_max', 10, 2)->nullable(); // الحد الأعلى للتحمل في الزيارة
            $t->decimal('approval_over', 10, 2)->nullable(); // البند الذي يتجاوز هذا المبلغ يحتاج موافقة مسبقة
            $t->json('excluded')->nullable(); // {"categories":[…], "products":[…]} غير مغطاة
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('patient_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $t->foreignId('insurance_plan_id')->constrained()->cascadeOnDelete();
            $t->string('member_no', 40); // رقم العضوية في البطاقة
            $t->string('policy_no', 40)->nullable();
            $t->date('expires_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('medical_visits', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('party_id')->constrained('parties');
            $t->foreignId('medical_clinic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('appointment_provider_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('patient_policy_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 10)->default('consult'); // consult | followup
            $t->string('status', 12)->default('waiting'); // waiting | in_room | done | billed | cancelled
            $t->string('complaint', 500)->nullable();
            $t->json('vitals')->nullable();
            $t->string('diagnosis', 1000)->nullable();
            $t->json('icd')->nullable(); // [{code, name}]
            $t->text('plan')->nullable();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('insurance_approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('medical_visit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('patient_policy_id')->constrained();
            $t->string('status', 10)->default('pending'); // pending | approved | partial | rejected
            $t->decimal('requested', 12, 2)->default(0);
            $t->decimal('approved', 12, 2)->default(0);
            $t->string('reference', 40)->nullable(); // رقم الموافقة من الشركة
            $t->string('note', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });

        Schema::create('medical_visit_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('medical_visit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('name', 160);
            $t->decimal('quantity', 10, 2)->default(1);
            $t->decimal('price', 12, 2);
            $t->boolean('needs_approval')->default(false);
            $t->foreignId('insurance_approval_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('approved_amount', 12, 2)->nullable(); // null = لم يُبت فيه
            $t->timestamps();
        });

        Schema::create('insurance_claims', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('insurance_company_id')->constrained();
            $t->string('number', 30);
            $t->string('status', 10)->default('draft'); // draft | submitted | accepted | partial | rejected | paid
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->decimal('claimed', 12, 2)->default(0);
            $t->decimal('accepted', 12, 2)->default(0);
            $t->decimal('rejected', 12, 2)->default(0);
            $t->decimal('paid', 12, 2)->default(0);
            $t->string('reference', 40)->nullable(); // رقم الدفعة لدى الشركة
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete(); // سند القبض
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        // حصة شركة التأمين من كل فاتورة: تنتظر المطالبة ثم يُبت فيها
        Schema::create('insurance_claim_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('insurance_company_id')->constrained();
            $t->foreignId('insurance_claim_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->constrained();
            $t->foreignId('party_id')->constrained('parties'); // المريض
            $t->foreignId('patient_policy_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source_type', 30)->nullable(); // medical_visit | lab_order
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('approval_ref', 40)->nullable();
            $t->date('service_date');
            $t->decimal('gross', 12, 2); // إجمالي الفاتورة
            $t->decimal('patient_share', 12, 2);
            $t->decimal('amount', 12, 2); // حصة الشركة المطالب بها
            $t->decimal('rejected', 12, 2)->default(0);
            $t->string('reject_reason', 255)->nullable();
            $t->timestamps();
            $t->index(['insurance_company_id', 'insurance_claim_id'], 'icl_company_claim');
        });

        Schema::table('lab_orders', function (Blueprint $t) {
            $t->foreignId('medical_visit_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->after('invoice_request_id')->constrained()->nullOnDelete();
        });

        // مرفقات ملف المريض (تقارير وصور وأشعة خارجية)
        Schema::create('patient_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $t->foreignId('medical_visit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 160);
            $t->string('path', 255);
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_files');
        Schema::table('lab_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('medical_visit_id');
            $t->dropConstrainedForeignId('invoice_id');
        });
        Schema::dropIfExists('insurance_claim_lines');
        Schema::dropIfExists('insurance_claims');
        Schema::dropIfExists('medical_visit_items');
        Schema::dropIfExists('insurance_approvals');
        Schema::dropIfExists('medical_visits');
        Schema::dropIfExists('patient_policies');
        Schema::dropIfExists('insurance_plans');
        Schema::dropIfExists('insurance_companies');
        Schema::dropIfExists('patient_profiles');
        Schema::table('appointment_providers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('medical_clinic_id');
            $t->dropColumn(['specialty', 'license_no', 'consult_fee', 'followup_fee', 'followup_days']);
        });
        Schema::dropIfExists('medical_clinics');
    }
};
