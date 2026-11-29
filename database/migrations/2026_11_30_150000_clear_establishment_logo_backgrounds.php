<?php

use App\Support\LogoBackground;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** الشعارات المرفوعة قبل خيار «خلفية شفافة» في محرر الشعار: تُحفظ PNG بخلفية شفافة (طلب حسن: الشعار يناسب الوضعين). الملف الأصلي يبقى في logos/ للرجوع إليه */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('local');
        foreach (DB::table('establishments')->whereNotNull('settings')->get(['id', 'settings']) as $est) {
            $settings = json_decode($est->settings, true) ?: [];
            $path = $settings['invoice']['logo'] ?? null;
            if (! $path || ! $disk->exists($path) || ! ($png = LogoBackground::clear($disk->get($path)))) {
                continue;
            }
            $new = 'logos/est-'.$est->id.'-'.time().'-clear.png';
            $disk->put($new, $png);
            $settings['invoice']['logo'] = $new;
            DB::table('establishments')->where('id', $est->id)->update(['settings' => json_encode($settings, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        //
    }
};
