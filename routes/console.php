<?php

use App\Models\ZatcaEgsUnit;
use App\Zatca\Reporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// إرسال الفواتير الموقّعة للهيئة (الإبلاغ خلال 24 ساعة) — يشتغل كل دقيقة
Artisan::command('zatca:report {--limit=50} {--invoice=}', function (Reporter $reporter) {
    // الشهادات المنتهية توقف التوقيع
    $expired = ZatcaEgsUnit::where('status', 'active')->where('certificate_expires_at', '<', now())->update(['status' => 'expired']);
    $r = $reporter->run((int) $this->option('limit'), $this->option('invoice') ? (int) $this->option('invoice') : null);
    $this->info("أُرسلت {$r['sent']}: مقبولة {$r['accepted']}، لم تنجح {$r['failed']}".($expired ? "، وحدات انتهت شهادتها {$expired}" : ''));
})->purpose('إبلاغ/اعتماد الفواتير المعلقة لدى هيئة الزكاة');

Schedule::command('zatca:report')->everyMinute()->withoutOverlapping();
