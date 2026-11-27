<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بطاقات الهدايا والقسائم (قيمة مخزنة): التزام على المنشأة (2109) حتى تُستخدم في فاتورة أو تنتهي.
 * - gift: تنباع بالصندوق (بدون ضريبة وقت البيع — قسيمة متعددة الأغراض، الضريبة على الفاتورة عند الاستخدام).
 * - promo: هدية ترويجية مجانية (مصروف تسويق 5224 مقابل الالتزام).
 * - credit: رصيد استرجاع (قسيمة مرتجع) يصدر من إشعار دائن بدل رد النقد.
 * كل حركة على الرصيد في gift_card_transactions (balance_after للكشف).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 32);
            $t->string('pin', 8)->nullable();
            $t->string('public_token', 40)->unique(); // رابط فحص الرصيد العام (QR على البطاقة)
            $t->string('type', 10)->default('gift'); // gift|promo|credit
            $t->string('status', 12)->default('active'); // active|redeemed|expired|cancelled
            $t->decimal('initial_amount', 12, 2);
            $t->decimal('balance', 12, 2);
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('recipient_name')->nullable();
            $t->string('recipient_phone', 30)->nullable();
            $t->string('message', 255)->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete(); // إشعار المرتجع اللي أصدر رصيد الاسترجاع
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('batch', 20)->nullable(); // إصدار جماعي
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('gift_card_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12); // issue|redeem|refund|topup|expire|cancel|extend
            $t->decimal('amount', 12, 2); // موجب = يزيد الرصيد
            $t->decimal('balance_after', 12, 2);
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            // الحساب المقابل للحركات بدون فاتورة ولا صندوق (ترويجي/انتهاء/إلغاء بدون رد)
            $t->string('counter', 30)->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['gift_card_id', 'id']);
        });

        Schema::table('invoice_payments', fn (Blueprint $t) => $t->foreignId('gift_card_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('invoice_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('gift_card_id'));
        Schema::dropIfExists('gift_card_transactions');
        Schema::dropIfExists('gift_cards');
    }
};
