<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الشيكات: شيك مستلم من عميل (تحت التحصيل) أو صادر لمورد، مربوط بسند القبض/الصرف.
 * المبلغ يقعد في حساب وسيط (شيكات تحت التحصيل / شيكات صادرة) لين يتحصّل في البنك أو يرتد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 3); // in = مستلم، out = صادر
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cash_movement_id')->unique()->constrained()->cascadeOnDelete(); // السند
            $t->string('number', 40);
            $t->string('bank_name', 100);
            $t->date('due_date');
            $t->decimal('amount', 16, 2);
            $t->string('status', 12)->default('pending')->index(); // pending | collected | bounced | cancelled
            $t->foreignId('bank_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $t->foreignId('account_transfer_id')->nullable()->constrained()->nullOnDelete();
            $t->date('settled_on')->nullable();
            $t->timestamp('bounced_at')->nullable();
            $t->string('bounce_reason')->nullable();
            $t->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'direction', 'status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
    }
};
