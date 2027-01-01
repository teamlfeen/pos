<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أرقام فواتير محجوزة لجهاز نقطة البيع (BUG-5335): يأخذها الجهاز وهو متصل، فإن انقطع الاتصال طبع الفاتورة
 * الضريبية المبسطة برقمها النهائي فورًا، ثم تُسجَّل بالرقم نفسه وتُرفع إلى الهيئة عند المزامنة.
 * السلسلة مستقلة لكل صندوق (‎INV-<الفرع>-R<الصندوق>-…) فلا تظهر فجوات في سلسلة الفرع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_invoice_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $table->string('device', 40); // معرّف الجهاز في متصفحه، فلا يأخذ جهازان على الصندوق نفسه الرقم نفسه
            $table->unsignedInteger('seq');
            $table->string('number', 60);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->unique(['cash_register_id', 'seq']);
            $table->index(['cash_register_id', 'device', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_invoice_numbers');
    }
};
