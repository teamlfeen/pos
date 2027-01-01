<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الإحالة بالعمولة (TAS-2974): لكل عميل رمز إحالة، والعميل الجديد يُنسب لمن أحاله،
 * والطلب الإلكتروني يحمل المحيل ومكافأته، وحركة النقاط ترتبط بالطلب.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->string('referral_code', 12)->nullable();
            $table->foreignId('referred_by_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->timestamp('referred_at')->nullable();
            $table->unique(['establishment_id', 'referral_code']);
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('referrer_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->unsignedInteger('referral_points')->default(0);
        });
        Schema::table('loyalty_transactions', function (Blueprint $table) {
            $table->foreignId('online_order_id')->nullable()->constrained('online_orders')->nullOnDelete();
            $table->string('type', 20)->change(); // referral_reverse
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('online_order_id'));
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referrer_party_id');
            $table->dropColumn('referral_points');
        });
        Schema::table('parties', function (Blueprint $table) {
            $table->dropUnique(['establishment_id', 'referral_code']);
            $table->dropConstrainedForeignId('referred_by_id');
            $table->dropColumn(['referral_code', 'referred_at']);
        });
    }
};
