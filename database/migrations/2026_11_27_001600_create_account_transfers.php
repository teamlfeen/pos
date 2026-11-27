<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // تحويل بين الحسابات المالية (صندوق ↔ بنك ↔ محفظة): حركتين طالع وداخل بنفس السند، والإلغاء يعكسهم
    public function up(): void
    {
        Schema::create('account_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('from_account_id')->constrained('financial_accounts');
            $table->foreignId('to_account_id')->constrained('financial_accounts');
            $table->decimal('amount', 14, 2);
            $table->decimal('fee', 14, 2)->default(0); // رسوم التحويل تنخصم من المصدر كمصروف
            $table->date('transfer_date');
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('posted'); // posted | cancelled
            $table->foreignId('user_id')->constrained();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transfers');
    }
};
