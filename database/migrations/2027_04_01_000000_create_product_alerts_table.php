<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «غير متاح حاليًا» (TAS-3409): الصنف موقوف حتى يتيحه التاجر أو حتى موعد عودته (back_at اختياري)، ويختلف عن «نفد اليوم» في الفرع.
 * ومن ينتظر إتاحته في المنيو («نبّهني عند الإتاحة») يُسجَّل برقم جواله ويصله إشعار واحد عند الإتاحة.
 * ونافذة بطاقة الولاء عند دخول العميل للمنيو لا تُعرض ثانية بعد إغلاقها (parties.wallet_offer_seen_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('unavailable_at')->nullable()->after('is_active');
            $table->timestamp('back_at')->nullable()->after('unavailable_at');
        });
        // نافذة بطاقة الولاء في المنيو تُعرض مرة واحدة حتى يضيفها العميل أو يغلقها
        Schema::table('parties', function (Blueprint $table) {
            $table->timestamp('wallet_offer_seen_at')->nullable();
        });
        Schema::create('product_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('locale', 5)->default('ar');
            $table->timestamp('notified_at')->nullable();
            $table->string('channel', 10)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'phone']);
            $table->index(['establishment_id', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_alerts');
        Schema::table('parties', function (Blueprint $table) {
            $table->dropColumn('wallet_offer_seen_at');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['unavailable_at', 'back_at']);
        });
    }
};
