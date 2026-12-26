<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تحويل نقاط الإحالة إلى مال (متابعة TAS-2974): رصيد شراء فوري في بطاقة رصيد،
 * أو طلب سحب نقدي أو تحويل بنكي يعتمده التاجر ويدفعه من صندوقه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_cashouts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $table->string('kind', 10);            // credit | cash
            $table->string('status', 10);          // pending | paid | rejected | cancelled
            $table->unsignedInteger('points');
            $table->decimal('amount', 12, 2);
            $table->decimal('unit', 10, 4);        // قيمة النقطة وقت الطلب
            $table->string('iban', 34)->nullable();
            $table->string('holder', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('loyalty_transaction_id')->nullable()->constrained('loyalty_transactions')->nullOnDelete();
            $table->foreignId('gift_card_id')->nullable()->constrained('gift_cards')->nullOnDelete();
            $table->foreignId('cash_movement_id')->nullable()->constrained('cash_movements')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
            $table->index(['party_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_cashouts');
    }
};
