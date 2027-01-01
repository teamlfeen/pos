<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تغيير النشاط بطلب (TAS-3141): بعد إنشاء المنشأة لا يضيف التاجر نشاطًا ولا يغيّر نوعه ولا يوقفه مباشرة، بل يرسل طلبًا
 * تقبله المنصة (فيُطبَّق) أو ترفضه بسبب. يوسّع طلبات فتح الفئة (sector_requests) بدل جدول جديد:
 * type = sector (الطلب القديم) | add | change | stop، والنشاط الحالي (activity_id ونوعه وقت الطلب) والنوع المطلوب واسمه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sector_requests', function (Blueprint $table) {
            $table->string('type', 10)->default('sector')->after('user_id');
            $table->foreignId('activity_id')->nullable()->after('type')->constrained()->nullOnDelete();
            $table->string('from_kind', 40)->nullable()->after('activity_id');
            $table->string('kind', 40)->nullable()->after('sector');
            $table->string('name', 100)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('sector_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('activity_id');
            $table->dropColumn(['type', 'from_kind', 'kind', 'name']);
        });
    }
};
