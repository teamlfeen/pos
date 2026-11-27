<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سجل رقابة نقطة البيع: أصناف انحذفت أو نقصت كميتها، وفواتير انمسحت أو تعليقات انحذفت قبل الإصدار
        Schema::create('pos_voids', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $t->foreignId('register_session_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('action', 20); // line_removed | qty_reduced | sale_cleared | parked_deleted
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('item', 200)->nullable(); // اسم الصنف وقت الحذف (أو ملخص الفاتورة)
            $t->decimal('quantity', 12, 3)->default(0);
            $t->decimal('amount', 12, 2)->default(0); // القيمة اللي انشالت من الفاتورة شاملة الضريبة
            $t->unsignedSmallInteger('lines')->default(0);
            $t->string('reason', 200)->nullable();
            $t->string('client_id', 40); // معرّف الحدث من الجهاز (يمنع التكرار لو انرسل مرتين)
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->unique(['cash_register_id', 'client_id']);
            $t->index(['establishment_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_voids');
    }
};
