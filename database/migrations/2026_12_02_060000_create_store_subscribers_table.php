<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مشتركو عروض المتجر (TAS-2833): رقم جوال سجّله الزائر من نافذة منبثقة بموافقته على رسائل التسويق،
 * ويُحفظ عميلًا في المنشأة. parties.marketing_opt_in_at وقت موافقة العميل على رسائل التسويق.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_subscribers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('source', 20)->nullable(); // معرّف النافذة
            $table->string('source_title', 120)->nullable();
            $table->string('locale', 2)->default('ar');
            $table->string('ip', 45)->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->unique(['online_store_id', 'phone']);
            $table->index(['ip', 'created_at']);
        });
        Schema::table('parties', fn (Blueprint $table) => $table->timestamp('marketing_opt_in_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('marketing_opt_in_at'));
        Schema::dropIfExists('store_subscribers');
    }
};
