<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * أسعارنا للتاجر من أسعار بوليصات سلة (طلب حسن 21/12، TAS-3750): السعر شامل الضريبة حتى الوزن الأساسي، وكل كجم إضافي بسعره،
 * والسعر الثابت = بلا كجم إضافي. فلو إكسبرس وSent Express ولوجستيك ليست على شبكة مزودينا فلا تُضاف. لا يغيّر تفعيل الشركة.
 */
return new class extends Migration
{
    /** code => [السعر، الوزن الأساسي، الكجم الإضافي، مدة التوصيل، مواد تغليف مجانية] */
    private const PRICES = [
        'smsa' => [29.50, 15, 2.43, '2–7 أيام', false],
        'ajex' => [34.50, 10, 2.30, '1–3 أيام', false],
        'aramex' => [27.60, 15, 2.30, '2–7 أيام', true],
        'aymakan' => [27.60, 15, 2.30, '2–7 أيام', false],
        'jt' => [27.60, 15, 2.30, '1–3 أيام', false],
        'redbox' => [19.55, 15, 0, '1–3 أيام', false],
        'naqel' => [23.00, 15, 0, 'يوم واحد', false],
        'spl' => [28.75, 15, 1.15, '3–5 أيام', false],
    ];

    public function up(): void
    {
        Schema::table('platform_carriers', function (Blueprint $table) {
            $table->boolean('free_packaging')->default(false)->after('eta');
        });
        $now = now();
        foreach (self::PRICES as $code => [$cost, $weight, $perKg, $eta, $packaging]) {
            $row = DB::table('platform_carriers')->where('code', $code)->first();
            $set = ['cost' => $cost, 'cost_per_kg' => $perKg, 'base_weight' => $weight, 'eta' => $eta, 'free_packaging' => $packaging, 'updated_at' => $now];
            if ($row) {
                // سعر البيع المقترح للعميل لا يقل عن تكلفة التاجر
                $set['price'] = max((float) $row->price, $cost);
                $set['price_per_kg'] = max((float) $row->price_per_kg, $perKg);
                DB::table('platform_carriers')->where('id', $row->id)->update($set);
            } else {
                DB::table('platform_carriers')->insert($set + ['code' => $code, 'is_active' => false, 'price' => $cost, 'price_per_kg' => $perKg, 'created_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('platform_carriers', fn (Blueprint $table) => $table->dropColumn('free_packaging'));
    }
};
