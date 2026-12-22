<?php

use App\Support\HelpCenterSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * محرر المتجر والثيمات (TAS-3757): نسخ مسمّاة من تصميم المتجر، يحرر التاجر مسودتها ويعاينها ثم ينشرها.
 * settings لقطة كاملة بشكل online_stores.design نفسه، والنشر ينسخها إلى التصميم الحي ويسجّل نسخة في store_theme_versions
 * للاستعادة. ومقالة «الكود الخاص» في قسم «المتجر الإلكتروني» بمركز المساعدة إن كان المركز قد بُذر قبلها.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_themes', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('status', 12)->default('draft'); // draft | published (ثيم منشور واحد لكل متجر)
            $table->json('settings')->nullable(); // نسخة العمل: تُحفظ من المحرر ولا تظهر للعملاء قبل النشر
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['online_store_id', 'status']);
        });

        Schema::create('store_theme_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_theme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->json('settings'); // ما نُشر بالضبط
            $table->string('note', 120)->nullable(); // نشر، أو استعادة نسخة سابقة
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['store_theme_id', 'id']);
        });

        if (Schema::hasTable('help_articles') && ($cat = DB::table('help_categories')->where('slug', 'online-store')->value('id'))
            && ! DB::table('help_articles')->where('slug', HelpCenterSeed::CODE_SLUG)->exists()) {
            HelpCenterSeed::addArticle(HelpCenterSeed::codeArticle(), (int) $cat);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('help_articles')) {
            DB::table('help_articles')->where('slug', HelpCenterSeed::CODE_SLUG)->delete();
        }
        Schema::dropIfExists('store_theme_versions');
        Schema::dropIfExists('store_themes');
    }
};
