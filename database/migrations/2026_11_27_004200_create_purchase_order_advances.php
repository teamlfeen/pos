<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // دفعة مقدمة للمورد على أمر شراء: صرف (حركة صندوق) → تُخصم من فواتير الاستلام → الباقي يُسترد أو يتحول لرصيد المورد
        Schema::create('purchase_order_advances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->string('kind', 10); // paid|refunded|credited
            $t->decimal('amount', 14, 2);
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
        });
        Schema::table('purchases', function (Blueprint $t) {
            $t->decimal('advance_applied', 14, 2)->default(0); // المخصوم من الدفعة المقدمة لأمر الشراء
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('advance_applied'));
        Schema::dropIfExists('purchase_order_advances');
    }
};
