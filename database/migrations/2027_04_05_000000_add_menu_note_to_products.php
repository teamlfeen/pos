<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ملاحظة العميل على الصنف في المنيو (TAS-3428): صف «إضافة ملاحظة» في نافذة الصنف، مفعّل افتراضيًا،
 * ويوقفه التاجر لصنف لا يحتاج ملاحظة فلا يظهر الصف، والخادم يتجاهل ملاحظته.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('menu_note')->default(true)->after('store_gift');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('menu_note'));
    }
};
