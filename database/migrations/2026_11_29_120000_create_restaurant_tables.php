<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // وضع المطعم: الطاولات، والطلب المفتوح (محلي/سفري/توصيل) حتى الدفع، وتذاكر المطبخ (كل إرسال تذكرة بما أُضيف أو أُلغي)
        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('area', 60)->nullable(); // الصالة، الجلسات الخارجية، العائلات…
            $table->unsignedSmallInteger('seats')->default(4);
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['branch_id', 'is_active']);
        });

        Schema::create('restaurant_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('number'); // رقم الطلب اليومي في الفرع
            $table->string('service', 20)->default('dine_in'); // dine_in | takeaway | delivery
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->json('items');
            $table->decimal('total', 14, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('open'); // open | paid | cancelled
            $table->unsignedInteger('revision')->default(1); // يمنع حفظ نسختين من جهازين
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq')->default(1); // الإرسال رقم n للطلب نفسه
            $table->json('items'); // [{name, unit, qty, note, void}]
            $table->string('status', 20)->default('new'); // new | preparing | ready | served
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_tickets');
        Schema::dropIfExists('restaurant_orders');
        Schema::dropIfExists('dining_tables');
    }
};
