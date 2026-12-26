<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سند استلام العميل (TAS-2757): سند واحد لكل فاتورة بيع يقرّ فيه العميل باستلام البضاعة سليمة.
 * يُنشأ تلقائيًا حسب إعداد المنشأة (مبلغ أو أصناف أو تصنيفات أو تسليم مندوب المتجر) أو يدويًا من الفاتورة،
 * ويُعدّ مستلمًا حين يُحفظ توقيع المستلم على الشاشة أو صورة السند الورقي الموقّع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            // سبب الإنشاء: amount | product | category | courier | manual
            $table->string('reason', 12);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_id_number', 30)->nullable();
            $table->string('recipient_phone', 20)->nullable();
            // مسارات في القرص المحلي: صورة التوقيع (PNG) وصورة السند الورقي الموقّع
            $table->string('signature_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('prints')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_receipts');
    }
};
