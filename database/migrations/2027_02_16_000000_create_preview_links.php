<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * روابط المعاينة (TAS-3176): ينشئها فريق المنصة لنشاط مختار، ولكل رابط حساب معاينة مستقل مُجهز بالبيانات،
 * ودخول مباشر بلا كلمة مرور حتى انتهاء المدة أو الإيقاف، مع عدد مرات الدخول وآخر دخول.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preview_links', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('profile', 30);
            $table->json('attachments');
            $table->string('secret', 64);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('establishment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('disabled_at')->nullable();
            $table->unsignedInteger('visits')->default(0);
            $table->timestamp('last_visit_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preview_links');
    }
};
