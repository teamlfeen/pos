<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // تسليم جزئي لأمر البيع: كل فاتورة تسلّم جزء، والحجز = الكمية − المسلَّم
    public function up(): void
    {
        Schema::table('quotation_items', function (Blueprint $t) {
            $t->decimal('delivered_quantity', 14, 3)->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_items', fn (Blueprint $t) => $t->dropColumn('delivered_quantity'));
    }
};
