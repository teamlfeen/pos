<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3768: «مجتمع تجار لفين» منتدى عام: أقسام، ومواضيع بصور ووسوم، وردود، وإعجابات، و«أفضل إجابة»، ومتابعة،
 * وبلاغات للإشراف، وملف لكل تاجر باسم ظاهر يختاره (لا يظهر اسم المنشأة أبدًا)، وحظر من الكتابة.
 * الوسوم نص واحد بصيغة «,وسم,وسم,» فيُبحث فيها بـ LIKE على MySQL وSQLite معًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('description', 300)->nullable();
            $table->string('description_en', 300)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('community_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('display_name', 30)->unique();
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 300)->nullable();
            $table->unsignedBigInteger('banned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('community_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_category_id')->constrained('community_categories');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('platform_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->string('tags', 200)->nullable();
            $table->json('images')->nullable();
            $table->unsignedInteger('replies_count')->default(0);
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('best_reply_id')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->index(['community_category_id', 'last_activity_at'], 'community_topics_cat_activity');
            $table->index(['is_pinned', 'last_activity_at'], 'community_topics_pin_activity');
        });

        Schema::create('community_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_topic_id')->constrained('community_topics')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('platform_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->text('body');
            $table->unsignedInteger('likes_count')->default(0);
            $table->timestamps();
            $table->index(['community_topic_id', 'created_at'], 'community_replies_topic_created');
        });

        // likeable_type: topic | reply
        Schema::create('community_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('likeable_type', 10);
            $table->unsignedBigInteger('likeable_id');
            $table->timestamps();
            $table->unique(['user_id', 'likeable_type', 'likeable_id'], 'community_likes_unique');
            $table->index(['likeable_type', 'likeable_id'], 'community_likes_target');
        });

        Schema::create('community_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_topic_id')->constrained('community_topics')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['community_topic_id', 'user_id'], 'community_follows_unique');
        });

        Schema::create('community_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_topic_id')->constrained('community_topics')->cascadeOnDelete();
            $table->foreignId('community_reply_id')->nullable()->constrained('community_replies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('open');
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'community_topic_id'], 'community_reports_status_topic');
        });

        $now = now();
        $rows = [
            ['getting-started', 'البداية', 'Getting started', 'أسئلة البدء: التسجيل، وإعداد المنشأة، وأول خطوات النظام.', 'First steps: signing up, setting up your business and the basics.'],
            ['online-store', 'المتجر الإلكتروني', 'Online store', 'تصميم المتجر، والمنتجات، والطلبات، والنطاق.', 'Store design, products, orders and domains.'],
            ['pos', 'نقطة البيع', 'Point of sale', 'البيع في الفرع، والأجهزة، والطابعات، والورديات.', 'In-store selling, devices, printers and shifts.'],
            ['shipping', 'الشحن', 'Shipping', 'شركات الشحن، والأسعار، والبوالص، والتوصيل.', 'Carriers, rates, waybills and delivery.'],
            ['payments', 'المدفوعات', 'Payments', 'الدفع الإلكتروني، والتسويات، والفواتير.', 'Online payments, payouts and invoices.'],
            ['marketing', 'التسويق', 'Marketing', 'العروض، والكوبونات، والولاء، والحملات.', 'Offers, coupons, loyalty and campaigns.'],
            ['suggestions', 'الاقتراحات', 'Suggestions', 'اقترح ميزة جديدة أو تحسينًا، وصوّت لاقتراحات غيرك.', 'Suggest a feature or improvement, and like the ideas of others.'],
        ];
        DB::table('community_categories')->insert(array_map(fn ($r, $i) => [
            'slug' => $r[0], 'name' => $r[1], 'name_en' => $r[2], 'description' => $r[3], 'description_en' => $r[4],
            'sort' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $rows, array_keys($rows)));
    }

    public function down(): void
    {
        Schema::dropIfExists('community_reports');
        Schema::dropIfExists('community_follows');
        Schema::dropIfExists('community_likes');
        Schema::dropIfExists('community_replies');
        Schema::dropIfExists('community_topics');
        Schema::dropIfExists('community_members');
        Schema::dropIfExists('community_categories');
    }
};
