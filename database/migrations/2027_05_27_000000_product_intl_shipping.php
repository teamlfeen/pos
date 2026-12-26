<?php

use App\Support\HelpCenterSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * جاهزية الشحن الدولي (TAS-3759): رمز التنسيق الجمركي (HS، من 6 إلى 12 رقمًا) وبلد المنشأ (ISO2) لكل صنف،
 * ومقالة الشرح في قسم «الشحن والتوصيل» بمركز المساعدة إن كان المركز قد بُذر قبلها.
 * والتغييرات تُسجَّل في product_logs بإجراءات intl_row وintl_bulk وintl_import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('hs_code', 12)->nullable()->after('weight');
            $table->string('origin_country', 2)->nullable()->after('hs_code');
        });

        if (Schema::hasTable('help_articles') && ($cat = DB::table('help_categories')->where('slug', 'shipping')->value('id'))
            && ! DB::table('help_articles')->where('slug', HelpCenterSeed::INTL_SLUG)->exists()) {
            HelpCenterSeed::addArticle(HelpCenterSeed::intlArticle(), (int) $cat);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('help_articles')) {
            DB::table('help_articles')->where('slug', HelpCenterSeed::INTL_SLUG)->delete();
        }
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['hs_code', 'origin_country']);
        });
    }
};
