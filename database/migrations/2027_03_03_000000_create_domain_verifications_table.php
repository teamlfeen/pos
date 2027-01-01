<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// إثبات ملكية نطاق المتجر للمنصات الخارجية (TAS-3281): وسم meta في رأس الصفحات، أو ملف في جذر النطاق، أو سجل TXT.
// name = اسم الوسم أو اسم الملف أو مضيف السجل، وcontent = محتوى الوسم أو نص الملف أو قيمة السجل.
// check_result = نتيجة آخر «تحقق من الظهور» لكل رابط، وhistory = سجل الإضافة والتعديل والتحقق (آخر 20).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 30);
            $table->string('label', 120)->nullable();
            $table->string('method', 10);
            $table->string('name', 190);
            $table->text('content');
            $table->timestamp('checked_at')->nullable();
            $table->boolean('check_ok')->nullable();
            $table->json('check_result')->nullable();
            $table->json('history')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_verifications');
    }
};
