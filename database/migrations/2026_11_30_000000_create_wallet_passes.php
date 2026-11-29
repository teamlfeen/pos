<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بطاقة المحفظة: واحدة لكل بطاقة هدية أو عميل، ورقمها التسلسلي رابطها العام. updated_at = آخر تغيير في محتواها
        Schema::create('wallet_passes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10); // gift|member
            $t->foreignId('gift_card_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->nullable()->unique()->constrained('parties')->cascadeOnDelete();
            $t->string('serial', 32)->unique();
            $t->string('auth_token', 40); // ترويسة Apple Wallet عند طلب التحديث
            $t->timestamp('google_issued_at')->nullable(); // أُنشئ رابط الحفظ في Google Wallet، فتُحدَّث البطاقة هناك
            $t->timestamps();
        });
        // أجهزة Apple Wallet المسجلة للبطاقة (تصلها إشعارات التحديث)
        Schema::create('wallet_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wallet_pass_id')->constrained()->cascadeOnDelete();
            $t->string('device_id', 64);
            $t->string('push_token', 128);
            $t->timestamps();
            $t->unique(['wallet_pass_id', 'device_id']);
            $t->index('device_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_devices');
        Schema::dropIfExists('wallet_passes');
    }
};
