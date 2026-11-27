<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // استدعاء منتج (عيب مصنعي/سلامة): الصنف ومتغيراته، ونطاق اختياري بالدفعات أو الأرقام التسلسلية وفترة البيع
        Schema::create('product_recalls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->foreignId('product_id')->constrained();
            $table->string('reason', 20); // defect | safety | quality | labeling | other
            $table->string('action', 20); // refund | replace | repair | inspect
            $table->text('description')->nullable();
            $table->json('batches')->nullable(); // أرقام الدفعات (batch_no)
            $table->json('serials')->nullable(); // أرقام تسلسلية
            $table->date('sold_from')->nullable();
            $table->date('sold_to')->nullable();
            $table->foreignId('warranty_agent_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('block_sales')->default(true);
            $table->string('status', 10)->default('open'); // open | closed
            $table->text('message')->nullable(); // نص رسالة العميل
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['establishment_id', 'status']);
        });
        // كل سطر بيع متأثر = عميل نتواصل معه
        Schema::create('product_recall_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_recall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('serial', 191)->nullable();
            $table->string('batch_no', 100)->nullable();
            $table->string('status', 15)->default('pending'); // pending | contacted | returned | resolved | unreachable
            $table->string('note', 255)->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['product_recall_id', 'invoice_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_recall_contacts');
        Schema::dropIfExists('product_recalls');
    }
};
