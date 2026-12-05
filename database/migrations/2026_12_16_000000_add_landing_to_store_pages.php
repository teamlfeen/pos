<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحات الهبوط (TAS-2977): إخفاء رأس المتجر وتذييله، ورابط قصير /l/{code} يُربط بمؤثر اختياريًا،
 * وإحصاءات يومية لكل صفحة (الزيارات والنقرات والاشتراكات)، والطلب يحفظ آخر صفحة هبوط زارها العميل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_pages', function (Blueprint $table) {
            $table->boolean('hide_chrome')->default(false)->after('template');
            $table->string('code', 8)->nullable()->after('hide_chrome');
            $table->foreignId('influencer_id')->nullable()->after('code')->constrained()->nullOnDelete();
            $table->unique(['online_store_id', 'code']);
        });
        Schema::create('store_page_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_page_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('converts')->default(0);
            $table->unique(['store_page_id', 'day']);
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('store_page_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('store_page_id'));
        Schema::dropIfExists('store_page_stats');
        Schema::table('store_pages', function (Blueprint $table) {
            $table->dropUnique(['online_store_id', 'code']);
            $table->dropConstrainedForeignId('influencer_id');
            $table->dropColumn(['hide_chrome', 'code']);
        });
    }
};
