<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تعبئة المستندات (TAS-4065): ملف PDF أو صورة تُكتب فوقه حقول (نص، تاريخ، علامة، توقيع) في مواضع الضغط،
 * ثم يُنزَّل PDF مدمجًا. القالب (is_template) يحفظ الملف وحقوله لإعادة تعبئة الاتفاقية نفسها.
 * pages: مقاس كل صفحة بالملم [{w,h}]، وfields: [{id,type,page,x,y,w,h,size,value,bind,align}] والمواضع نسب 0–1 من الصفحة.
 * raster: الصفحات صور (ملف PDF لا يقرأ مستورده بنيته فتُرسم صفحاته في المتصفح وتُرفع صورًا).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fill_documents', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->boolean('is_template')->default(false);
            $t->foreignId('template_id')->nullable()->constrained('fill_documents')->nullOnDelete();
            $t->string('kind', 10); // pdf | image
            $t->string('path');
            $t->string('file_name', 190);
            $t->json('pages');
            $t->boolean('raster')->default(false);
            $t->json('fields')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'is_template', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fill_documents');
    }
};
