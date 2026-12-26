<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المختبر الطبي ومركز الأشعة (TAS-2982): دليل الفحوص (تحليل، وأشعة، وباقة) بمعاييرها وقيمها المرجعية حسب الجنس والعمر،
 * وطلب الفحص (من طبيب أو مباشرة) ببنود لكل منها باركود العينة وحالتها، والنتائج، وتقرير الأشعة ومرفقاته، والاعتماد والتسليم برابط آمن.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_tests', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12)->default('lab'); // lab | radiology | panel
            $t->string('code', 20);
            $t->string('name', 150);
            $t->string('name_en', 150)->nullable();
            $t->string('sample', 20)->nullable(); // نوع العينة للتحليل
            $t->string('modality', 20)->nullable(); // نوع جهاز الأشعة
            $t->unsignedSmallInteger('tat_hours')->default(24); // مدة ظهور النتيجة
            $t->decimal('price', 12, 2)->default(0);
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // صنف الفاتورة (خدمة)
            $t->text('template')->nullable(); // قالب تقرير الأشعة
            $t->string('instructions', 300)->nullable(); // تعليمات للمريض (صيام…)
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });
        Schema::create('lab_test_params', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lab_test_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('unit', 30)->nullable();
            $t->string('type', 10)->default('number'); // number | text
            $t->json('ranges')->nullable(); // [{sex, age_min, age_max, low, high, text}]
            $t->unsignedSmallInteger('sort')->default(0);
        });
        Schema::create('lab_panel_tests', function (Blueprint $t) {
            $t->foreignId('panel_id')->constrained('lab_tests')->cascadeOnDelete();
            $t->foreignId('test_id')->constrained('lab_tests')->cascadeOnDelete();
            $t->primary(['panel_id', 'test_id']);
        });
        Schema::create('lab_orders', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('patient_name', 120);
            $t->string('patient_phone', 20)->nullable();
            $t->string('patient_sex', 10)->nullable(); // male | female
            $t->date('patient_birth_date')->nullable();
            $t->string('source', 10)->default('walk_in'); // walk_in | doctor
            $t->string('doctor_name', 120)->nullable();
            $t->string('referrer', 120)->nullable(); // الجهة المحيلة
            $t->string('status', 12)->default('ordered');
            $t->decimal('total', 12, 2)->default(0);
            $t->json('panels')->nullable(); // الباقات المطلوبة بسعرها وقت الطلب: [{id, code, name, name_en, price}]
            $t->string('notes', 500)->nullable();
            $t->string('token', 43)->unique(); // رابط النتيجة للمريض
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('viewed_at')->nullable();
            $t->foreignId('invoice_request_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'status']);
        });
        Schema::create('lab_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lab_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lab_test_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('panel_id')->nullable()->constrained('lab_tests')->nullOnDelete();
            $t->string('kind', 12);
            $t->string('code', 20);
            $t->string('name', 150);
            $t->string('name_en', 150)->nullable();
            $t->decimal('price', 12, 2)->default(0);
            $t->string('sample', 20)->nullable();
            $t->string('modality', 20)->nullable();
            $t->string('barcode', 30)->nullable()->index();
            $t->string('status', 12)->default('ordered');
            $t->timestamp('collected_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamp('resulted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('report')->nullable(); // تقرير الأشعة أو ملاحظة التحليل
            $t->string('pacs_url', 500)->nullable();
            $t->json('attachments')->nullable(); // [{path, name}]
            $t->timestamps();
        });
        Schema::create('lab_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lab_order_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lab_test_param_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('unit', 30)->nullable();
            $t->string('value', 120)->nullable();
            $t->decimal('low', 14, 4)->nullable();
            $t->decimal('high', 14, 4)->nullable();
            $t->string('ref_text', 120)->nullable();
            $t->string('flag', 2)->nullable(); // L | H | A
            $t->unsignedSmallInteger('sort')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['lab_results', 'lab_order_items', 'lab_orders', 'lab_panel_tests', 'lab_test_params', 'lab_tests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
