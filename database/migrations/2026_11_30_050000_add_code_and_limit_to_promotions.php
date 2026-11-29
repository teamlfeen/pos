<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// العرض بكود (يُطبَّق فقط إذا أُدخل الكود في نقطة البيع أو المتجر) وحد اختياري لعدد مرات الاستخدام
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->after('name');
            $table->unsignedInteger('max_uses')->nullable()->after('code');
            $table->unsignedInteger('uses_count')->default(0)->after('max_uses');
            $table->unique(['establishment_id', 'code']);
        });
        Schema::table('online_order_items', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('promotion_name')->constrained()->nullOnDelete();
        });
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('promo_code', 40)->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn('promo_code'));
        Schema::table('online_order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
        });
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropUnique(['establishment_id', 'code']);
            $table->dropColumn(['code', 'max_uses', 'uses_count']);
        });
    }
};
