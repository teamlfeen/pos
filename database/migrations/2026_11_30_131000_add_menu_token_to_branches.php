<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** رابط قائمة الفرع العام (بلا طاولة): للسفري ووسائل التواصل */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', fn (Blueprint $t) => $t->string('menu_token', 32)->nullable()->unique());
        // تصنيفات المطعم الافتراضية بلا ترتيب: بترتيب الوجبة (المقبلات بعد الرئيسية، والحلويات أخيرًا)
        foreach (\App\Platform\StoreProvisioner::MENU_CATEGORIES as $i => $name) {
            DB::table('categories')->where(['name' => $name, 'sort' => 0])->update(['sort' => $i + 1]);
        }
        DB::table('branches')->whereNull('menu_token')->pluck('id')->each(fn ($id) => DB::table('branches')->where('id', $id)->update(['menu_token' => Str::random(32)]));
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->dropUnique(['menu_token']);
            $t->dropColumn('menu_token');
        });
    }
};
