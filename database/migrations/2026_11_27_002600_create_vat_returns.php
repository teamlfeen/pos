<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // إقرارات ضريبة القيمة المضافة المقدّمة: قيد تسوية 2102/1130 إلى 2106، والسداد/الاسترداد من حساب مالي
        Schema::create('vat_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('frequency', 20)->default('quarterly'); // quarterly | monthly
            $t->date('period_start');
            $t->date('period_end');
            $t->decimal('output_vat', 14, 2)->default(0); // من الإقرار (المستندات)
            $t->decimal('input_vat', 14, 2)->default(0);
            $t->decimal('net', 14, 2)->default(0);
            $t->decimal('books_output', 14, 2)->default(0); // المرحّل من الدفاتر وقت التقديم
            $t->decimal('books_input', 14, 2)->default(0);
            $t->string('reference', 60)->nullable(); // رقم الإقرار في بوابة الهيئة
            $t->date('filed_on');
            $t->date('previous_lock')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_returns');
    }
};
