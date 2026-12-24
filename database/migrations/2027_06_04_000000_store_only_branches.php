<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * نقطة البيع تتبع قناة «المحل» في الفروع (TAS-3920). ترحيل القنوات (TAS-3866) جعل كل فرع له مقر «محلًا»، ومنه فروع منشآت
 * اشتركت في المتجر الإلكتروني وحده. فالمنشأة التي اختارت خدماتها بلا نقطة بيع ولم تبع من صندوق قط تصير فروعها بلا مقر،
 * وتبقى قنواتها الأخرى، فلا تظهر لها نقطة البيع كما كانت قبل الترحيل.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscriptions')->whereNotNull('services')->select('establishment_id', 'services')->orderBy('id')->get()
            ->each(function ($s) {
                $services = json_decode((string) $s->services, true);
                if (! is_array($services) || ! $services || in_array('pos', $services, true)
                    || DB::table('invoices')->where('establishment_id', $s->establishment_id)->whereNull('online_order_id')->exists()) {
                    return;
                }
                foreach (DB::table('branches')->where('establishment_id', $s->establishment_id)->where('site_type', '!=', 'cloud')->get(['id', 'channels']) as $b) {
                    $channels = array_values(array_diff((array) json_decode((string) $b->channels, true), ['shop']));
                    DB::table('branches')->where('id', $b->id)->update(['site_type' => 'cloud', 'channels' => json_encode($channels ?: ['store'])]);
                }
            });
    }

    public function down(): void
    {
        // لا رجوع: الفرع بلا مقر يعيده التاجر محلًا من إعدادات الفرع
    }
};
