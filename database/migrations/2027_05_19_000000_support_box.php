<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صندوق الدعم في لوحة التاجر (TAS-3767): المحادثة الفورية مع دعم المنصة (kind=chat) بجانب التذاكر (kind=ticket)،
 * ومهلة الرد على التذكرة (due_at)، وأخبار المنصة التي تُكتب من /admin مع حالة القراءة لكل مستخدم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->string('kind', 8)->default('ticket')->after('channel');
            $t->timestamp('due_at')->nullable()->after('priority');
        });

        Schema::create('platform_news', function (Blueprint $t) {
            $t->id();
            $t->string('title', 160);
            $t->string('title_en', 160)->nullable();
            $t->text('body');
            $t->text('body_en')->nullable();
            $t->string('tag', 20)->default('feature');
            $t->string('image_path')->nullable();
            $t->string('link_url', 500)->nullable();
            $t->boolean('is_published')->default(false);
            $t->timestamp('published_at')->nullable();
            $t->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['is_published', 'published_at']);
        });

        Schema::create('platform_news_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('platform_news_id')->constrained('platform_news')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('read_at')->nullable();
            $t->unique(['user_id', 'platform_news_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_news_reads');
        Schema::dropIfExists('platform_news');
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropColumn(['kind', 'due_at']);
        });
    }
};
