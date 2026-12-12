<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سياسة الإضافة من المنصة (TAS-3074): متاحة للجميع، أو للمنشآت الحالية فقط (المسجّلة قبل available_before)، أو موقوفة،
 * مع إبقاء المشتركين حتى نهاية اشتراكهم، وشارة وملاحظة للتجار والسماح بالتجربة، وسجل لكل تغيير.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addon_prices', function (Blueprint $table) {
            $table->string('availability', 12)->default('all');
            $table->timestamp('available_before')->nullable();
            $table->boolean('keep_subscribers')->default(true);
            $table->boolean('allow_trial')->default(true);
            $table->string('badge', 10)->nullable();
            $table->string('notice', 300)->nullable();
            $table->string('notice_en', 300)->nullable();
        });

        Schema::create('addon_policy_changes', function (Blueprint $table) {
            $table->id();
            $table->string('addon_key', 40)->index();
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->json('changes');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_policy_changes');
        Schema::table('addon_prices', fn (Blueprint $t) => $t->dropColumn(['availability', 'available_before', 'keep_subscribers', 'allow_trial', 'badge', 'notice', 'notice_en']));
    }
};
