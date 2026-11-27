<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * برنامج ولاء النقاط: العميل يكسب نقاط على كل فاتورة، ويستبدلها كطريقة دفع في نقطة البيع.
 * كل حركة نقاط سطر في loyalty_transactions، والكسب «دفعة» لها متبقي وتاريخ انتهاء
 * (الاستبدال والانتهاء يستهلكون الأقدم انتهاءً أولاً). parties.loyalty_points = الرصيد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            $t->integer('loyalty_points')->default(0);
        });
        Schema::create('loyalty_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12); // earn, redeem, reverse, refund, expire, adjust
            $t->integer('points'); // موجب = إضافة، سالب = خصم
            $t->decimal('value', 12, 2)->default(0); // قيمة النقاط بالريال (الالتزام)
            $t->decimal('unit_value', 10, 4)->default(0); // قيمة النقطة الواحدة وقت الإضافة
            $t->integer('remaining')->default(0); // للإضافات: الباقي غير المستهلك
            $t->date('expires_on')->nullable();
            $t->integer('balance_after')->default(0);
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['party_id', 'remaining', 'expires_on']);
            $t->index(['establishment_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('loyalty_points'));
    }
};
