<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أدوات التسويق والتحليلات للمتجر (TAS-4162) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->text('marketing_secrets')->nullable(); // رموز الوصول للإرسال من الخادم (مشفّرة)
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('channel', 30)->nullable()->index(); // قناة الطلب للتقارير: google، meta، tiktok… أو direct
            $table->json('attribution')->nullable(); // المصدر والحملة ومعرّفات النقر ورحلة العميل
            $table->json('marketing_events')->nullable(); // الأحداث المرسلة (منع احتساب الشراء مرتين)
        });
        Schema::create('store_ad_spends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->date('day');
            $table->string('campaign', 120)->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->index(['online_store_id', 'day']);
        });
        Schema::create('store_short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('target', 500);
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('utm_term', 100)->nullable();
            $table->string('utm_content', 100)->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();
            $table->unique(['online_store_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_short_links');
        Schema::dropIfExists('store_ad_spends');
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'attribution', 'marketing_events']);
        });
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn('marketing_secrets');
        });
    }
};
