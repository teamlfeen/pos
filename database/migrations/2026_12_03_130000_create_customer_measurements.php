<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** محلات الخياطة: مقاسات العميل المحفوظة (له أو لأفراد أسرته) بقالب القطعة، والعربون المقبوض على أمر التفصيل */
    public function up(): void
    {
        Schema::create('customer_measurements', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            // صاحب المقاس: العميل نفسه (فارغ) أو أحد أفراد أسرته
            $t->string('person', 80)->nullable();
            // مفتاح القالب (thobe، abaya…) واسمه وقت الحفظ
            $t->string('template', 40);
            $t->string('template_label', 80);
            // {اسم المقاس: القيمة بالسنتيمتر}
            $t->json('measures');
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['party_id', 'updated_at']);
        });
        Schema::table('customer_deposits', function (Blueprint $t) {
            $t->foreignId('work_order_id')->nullable()->after('quotation_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_deposits', fn (Blueprint $t) => $t->dropConstrainedForeignId('work_order_id'));
        Schema::dropIfExists('customer_measurements');
    }
};
