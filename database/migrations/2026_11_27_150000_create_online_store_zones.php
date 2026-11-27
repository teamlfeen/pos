<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مناطق التوصيل: لكل منطقة (حي/مجموعة أحياء) رسومها وحدها الأدنى ومدتها — العميل يختار منطقته
        Schema::create('online_store_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('areas', 500)->nullable(); // الأحياء اللي تشملها (تظهر للعميل)
            $table->decimal('fee', 14, 2)->default(0);
            $table->decimal('min_order', 14, 2)->nullable(); // null = حد المتجر
            $table->decimal('free_over', 14, 2)->nullable(); // null = حد المتجر العام
            $table->unsignedSmallInteger('eta_minutes')->nullable(); // مدة التوصيل بعد التجهيز
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('zone_id')->nullable()->after('address')->constrained('online_store_zones')->nullOnDelete();
            $table->string('zone_name', 120)->nullable()->after('zone_id'); // نسخة وقت الطلب
            $table->unsignedSmallInteger('eta_minutes')->nullable()->after('zone_name');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zone_id');
            $table->dropColumn(['zone_name', 'eta_minutes']);
        });
        Schema::dropIfExists('online_store_zones');
    }
};
