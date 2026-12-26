<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TAS-3031: «تقييمات المنتجات» أساسية في كل متجر إلكتروني ولا تُوقف، فتعود مفعّلة لكل المتاجر:
 * تُحذف من قائمة إضافات المتجر ومن أسعار الإضافات، ويُحذف مفتاح التشغيل من إعداد التقييمات.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('online_stores')->select('id', 'addons', 'reviews')->orderBy('id')->each(function ($s) {
            $set = [];
            if ($s->addons !== null && in_array('store_reviews', $addons = (array) json_decode($s->addons, true), true)) {
                $set['addons'] = json_encode(array_values(array_diff($addons, ['store_reviews'])));
            }
            if ($s->reviews !== null && array_key_exists('on', $reviews = (array) json_decode($s->reviews, true))) {
                unset($reviews['on']);
                $set['reviews'] = json_encode($reviews);
            }
            if ($set) {
                DB::table('online_stores')->where('id', $s->id)->update($set);
            }
        });
        DB::table('addon_prices')->where('addon_key', 'store_reviews')->delete();
    }

    public function down(): void {}
};
