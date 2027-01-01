<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الكاش باك (TAS-3373، المرحلة 4 من المحفظة الموحدة): رصيد مالي مستقل عن النقاط لكل عميل في متجره.
 * كل حركة سطر في cashback_transactions، والإضافة «دفعة» لها متبقٍ وتاريخ انتهاء
 * (الاستعمال والانتهاء يستهلكان الأقرب انتهاءً أولًا). parties.cashback_balance = الرصيد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            $t->decimal('cashback_balance', 12, 2)->default(0);
        });
        Schema::create('cashback_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12); // earn, redeem, reverse, refund, expire, adjust
            $t->decimal('amount', 12, 2); // موجب = إضافة، سالب = خصم
            $t->decimal('remaining', 12, 2)->default(0); // للإضافات: الباقي غير المستهلك
            $t->date('expires_on')->nullable();
            $t->decimal('balance_after', 12, 2)->default(0);
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['party_id', 'remaining', 'expires_on']);
            $t->index(['establishment_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashback_transactions');
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('cashback_balance'));
    }
};
