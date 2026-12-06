<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بوابة المسوقين (TAS-3127): التسجيل الذاتي بانتظار الاعتماد (الرمز يُولَّد عند الاعتماد)، والمدينة وقنوات التسويق
 * والموافقة على الشروط والسجل التجاري (لمنع العمولة على متجره)، ونسبة خاصة لكل مسوّق، ونقرات الرابط يوميًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketers', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->change();
            $table->string('status', 10)->default('approved')->after('code'); // pending | approved | rejected
            $table->string('city', 60)->nullable()->after('email');
            $table->json('channels')->nullable()->after('city');
            $table->string('cr_number', 20)->nullable()->after('channels');
            $table->timestamp('terms_at')->nullable()->after('cr_number');
            $table->string('reject_reason', 255)->nullable()->after('status');
            $table->timestamp('decided_at')->nullable()->after('reject_reason');
            $table->string('commission_type', 5)->nullable()->after('decided_at'); // null = نسب المنصة
            $table->decimal('commission', 10, 4)->nullable()->after('commission_type');
        });

        Schema::create('marketer_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketer_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('clicks')->default(0);
            $table->unique(['marketer_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketer_clicks');
        Schema::table('marketers', function (Blueprint $table) {
            $table->dropColumn(['status', 'city', 'channels', 'cr_number', 'terms_at', 'reject_reason', 'decided_at', 'commission_type', 'commission']);
        });
    }
};
