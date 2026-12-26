<?php

use App\Support\HelpCenterSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3748 (طلب حسن 21/12): مركز مساعدة عام لنظام لفين يُدار من لوحة المنصة: أقسام ومقالات بالعربية والإنجليزية
 * (Markdown، وأسئلة شائعة، وفيديو، والدول، والشاشات المرتبطة)، وتقييم «مفيد؟» بسببه، وكلمات البحث لتحسين المحتوى.
 * ويُضاف محتوى البداية (HelpCenterSeed) مرة واحدة إن كانت الجداول فارغة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('description', 300)->nullable();
            $table->string('description_en', 300)->nullable();
            $table->string('icon', 30)->default('book');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_category_id')->constrained('help_categories')->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('title', 200);
            $table->string('title_en', 200)->nullable();
            $table->string('summary', 400)->nullable();
            $table->string('summary_en', 400)->nullable();
            $table->mediumText('body');
            $table->mediumText('body_en')->nullable();
            $table->json('faqs')->nullable();
            $table->string('video_url', 300)->nullable();
            $table->json('countries')->nullable();
            $table->json('screens')->nullable();
            $table->string('status', 12)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'help_category_id', 'sort']);
        });

        Schema::create('help_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_article_id')->constrained('help_articles')->cascadeOnDelete();
            $table->boolean('helpful');
            $table->string('reason', 30)->nullable();
            $table->string('comment', 500)->nullable();
            $table->string('locale', 5)->default('ar');
            $table->string('visitor', 64);
            $table->timestamps();
            $table->unique(['help_article_id', 'visitor']);
        });

        Schema::create('help_searches', function (Blueprint $table) {
            $table->id();
            $table->string('term', 100)->unique();
            $table->string('label', 100)->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('misses')->default(0);
            $table->timestamp('last_at')->nullable();
            $table->timestamps();
        });

        HelpCenterSeed::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('help_searches');
        Schema::dropIfExists('help_feedback');
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('help_categories');
    }
};
