<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «المنتجات الرقمية» صارت إضافة (طلب حسن #34 في TAS-3748): المنشأة التي لها منتج رقمي (ولو محذوفًا) تبقى شاشاتها تعمل،
 * فتُضاف الإضافة إلى قائمتها الصريحة. والقائمة null (الكل، المنشآت القديمة) لا تتغير.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('products')->where('type', 'digital')->distinct()->pluck('establishment_id')->all();
        DB::table('establishments')->whereIn('id', $ids)->whereNotNull('addons')->select('id', 'addons')->orderBy('id')->each(function ($e) {
            $addons = (array) json_decode($e->addons, true);
            if (! in_array('digital_goods', $addons, true)) {
                DB::table('establishments')->where('id', $e->id)->update(['addons' => json_encode([...$addons, 'digital_goods'])]);
            }
        });
    }

    public function down(): void
    {
        DB::table('establishments')->whereNotNull('addons')->select('id', 'addons')->orderBy('id')->each(function ($e) {
            $addons = (array) json_decode($e->addons, true);
            if (in_array('digital_goods', $addons, true)) {
                DB::table('establishments')->where('id', $e->id)->update(['addons' => json_encode(array_values(array_diff($addons, ['digital_goods'])))]);
            }
        });
    }
};
