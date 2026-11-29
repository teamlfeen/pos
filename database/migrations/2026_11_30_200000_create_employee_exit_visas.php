<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** تأشيرة الخروج والعودة لكل موظف: تحدد حالة دوامه (خارج المملكة) وتنبّه قبل انتهاء مدتها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_exit_visas', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10)->default('single'); // single | multiple
            $t->string('number', 30)->nullable();
            $t->date('issued_on')->nullable();
            $t->date('departs_on')->nullable(); // تاريخ الخروج (فارغ = لم يغادر بعد)
            $t->unsignedSmallInteger('duration_days');
            $t->date('return_by')->nullable(); // تاريخ العودة المتوقع = الخروج + المدة
            $t->date('returned_on')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['employee_id', 'departs_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_exit_visas');
    }
};
