<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** تسجيل العميل نفسه من رمز QR على شاشة العميل: نقطة البيع تلتقطه وتختاره في الفاتورة الحالية */
    public function up(): void
    {
        Schema::create('display_signups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $t->boolean('is_new')->default(true);
            $t->timestamp('picked_at')->nullable();
            $t->timestamps();
            $t->index(['cash_register_id', 'picked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_signups');
    }
};
