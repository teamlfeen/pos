<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فئات النشاط المسموحة لكل منشأة (TAS-2972): المنصة تقفل المنشأة على قطاعات من دليل الأنشطة حسب السجل التجاري أو تفتحها
 * (establishments.activity_access: locked وsectors والسجل)، ونشاط السجل كما كتبه التاجر في طلب التوثيق (legal_activity)،
 * وطلبات فتح فئة من التاجر (sector_requests).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->json('activity_access')->nullable();
            $table->string('legal_activity', 200)->nullable();
        });
        Schema::create('sector_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sector', 30);
            $table->string('reason', 500)->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('decided_by', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sector_requests');
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn(['activity_access', 'legal_activity']));
    }
};
