<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** أوامر الشغل للورش (إضافة workshop): استلام جهاز أو مركبة، وتقرير الفني وصوره، وقطع الغيار والأجور، ثم فاتورة عبر طلب للصندوق */
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->string('number', 40);
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('customer_name', 120)->nullable();
            $t->string('customer_phone', 20)->nullable();
            $t->string('item', 150);
            $t->string('identifier', 60)->nullable();
            $t->text('problem');
            $t->text('report')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 20)->default('new');
            $t->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('estimate', 12, 2)->nullable();
            $t->json('items')->nullable();
            $t->date('promised_on')->nullable();
            $t->foreignId('invoice_request_id')->nullable()->constrained('invoice_requests')->nullOnDelete();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('user_id')->constrained('users');
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->index(['establishment_id', 'status']);
        });
        Schema::create('work_order_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('caption', 120)->nullable();
            $t->foreignId('user_id')->constrained('users');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_photos');
        Schema::dropIfExists('work_orders');
    }
};
