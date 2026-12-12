<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقاط لفين (TAS-3375، المرحلة 6 من المحفظة الموحدة): برنامج نقاط على مستوى المنصة تديره إدارة لفين.
 * الرصيد على الحساب الموحّد (customer_accounts.lfeen_points) لا على عميل المتجر، فيكسب العميل في متجر ويستبدل في آخر.
 * كل حركة سطر في lfeen_point_transactions مع المتجر الذي تمت فيه، والإضافة «دفعة» لها متبقٍ وتاريخ انتهاء
 * (الاستبدال والانتهاء يستهلكان الأقرب انتهاءً أولًا). والتسوية الشهرية مع كل متجر في lfeen_settlements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_accounts', function (Blueprint $t) {
            $t->integer('lfeen_points')->default(0);
        });
        Schema::create('lfeen_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->date('period_start');
            $t->date('period_end');
            $t->integer('issued_points')->default(0);
            $t->decimal('issued_fee', 12, 2)->default(0); // على المتجر: رسوم النقاط التي منحها
            $t->integer('redeemed_points')->default(0);
            $t->decimal('redeemed_value', 12, 2)->default(0); // للمتجر: قيمة النقاط المستبدلة عنده
            $t->decimal('net', 12, 2)->default(0); // موجب = لفين تدفع للمتجر، سالب = المتجر يدفع للفين
            $t->string('status', 12)->default('open'); // open, paid
            $t->timestamp('paid_at')->nullable();
            $t->string('reference')->nullable();
            $t->unsignedBigInteger('paid_by_admin_id')->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'period_start']);
        });
        Schema::create('lfeen_point_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $t->foreignId('establishment_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12); // earn, redeem, refund, reverse, adjust, expire
            $t->integer('points'); // موجب = إضافة، سالب = خصم
            $t->decimal('unit_value', 10, 4)->default(0); // قيمة النقطة وقت الحركة
            $t->decimal('value', 12, 2)->default(0); // قيمة الحركة بالريال (الاستبدال والرد)
            $t->decimal('fee', 12, 2)->default(0); // رسوم المنح على المتجر (للكسب وعكسه)
            $t->integer('remaining')->default(0); // للإضافات: الباقي غير المستهلك
            $t->date('expires_on')->nullable();
            $t->integer('balance_after')->default(0);
            $t->foreignId('lfeen_settlement_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['customer_account_id', 'remaining', 'expires_on'], 'lfeen_pt_fifo_idx');
            $t->index(['establishment_id', 'type', 'created_at'], 'lfeen_pt_store_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lfeen_point_transactions');
        Schema::dropIfExists('lfeen_settlements');
        Schema::table('customer_accounts', fn (Blueprint $t) => $t->dropColumn('lfeen_points'));
    }
};
