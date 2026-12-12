<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TAS-3008: إضافة «تقييمات المنتجات» صارت تشغّل التقييم وتوقفه (بدل reviews.on)، فتبقى حالة كل متجر كما كانت:
 * المتجر بإضافات محددة يأخذها إن كان التقييم يعمل فيه، والمتجر بالإضافات الافتراضية (وصارت تشملها) يُحدَّد له ما عداها إن كان أوقفه.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('online_stores')->select('id', 'addons', 'reviews')->orderBy('id')->each(function ($s) {
            $addons = $s->addons === null ? null : (array) json_decode($s->addons, true);
            $on = (bool) (((array) json_decode((string) $s->reviews, true))['on'] ?? true);
            if ($addons === null && ! $on) {
                $addons = ['store_coupons'];
            } elseif ($addons !== null && $on && ! in_array('store_reviews', $addons, true)) {
                $addons[] = 'store_reviews';
            } else {
                return;
            }
            DB::table('online_stores')->where('id', $s->id)->update(['addons' => json_encode(array_values($addons))]);
        });
    }

    public function down(): void {}
};
