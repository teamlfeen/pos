<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // عربون العميل: مبلغ مقبوض مقدماً (التزام على المنشأة) يُخصم من فواتيره لاحقاً أو يُرد
        Schema::create('customer_deposits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->string('number', 40);
            $t->date('received_on');
            $t->decimal('amount', 14, 2);
            $t->decimal('used_amount', 14, 2)->default(0);
            $t->decimal('refunded_amount', 14, 2)->default(0);
            $t->string('status', 20)->default('open'); // open | used | refunded
            $t->string('purpose', 255)->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['party_id', 'status']);
        });

        // استخدام العربون: سداد فاتورة (invoice_id) أو رد للعميل (cash_movement_id)
        Schema::create('customer_deposit_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_deposit_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // invoice | refund
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 14, 2);
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        // مصروف مدفوع مقدماً (إيجار سنوي، تأمين، اشتراكات) يُطفأ على الأشهر بالتساوي
        Schema::create('prepaid_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 40);
            $t->string('expense_type', 30);
            $t->string('description', 255);
            $t->decimal('amount', 14, 2);
            $t->date('paid_on');
            $t->string('start_month', 7); // Y-m
            $t->unsignedSmallInteger('months');
            $t->decimal('amortized_amount', 14, 2)->default(0);
            $t->string('status', 20)->default('active'); // active | completed | closed
            $t->string('reference', 100)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('prepaid_amortizations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prepaid_expense_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7);
            $t->decimal('amount', 14, 2);
            $t->boolean('is_early_close')->default(false);
            $t->timestamps();
            $t->unique(['prepaid_expense_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prepaid_amortizations');
        Schema::dropIfExists('prepaid_expenses');
        Schema::dropIfExists('customer_deposit_uses');
        Schema::dropIfExists('customer_deposits');
    }
};
