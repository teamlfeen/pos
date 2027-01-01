<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TAS-3944: ختم بطاقة الأختام الافتراضي صار رسم النشاط (كوب للمقهى، وسيارة للمغسلة…) بدل علامة الصح.
 * علامة الصح كانت الافتراضي المحفوظ مع أي حفظ لتصميم البطاقة، فتنتقل إلى «بحسب النشاط»، ويبقى من اختار شكلًا آخر على اختياره.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('establishments')->whereNotNull('settings')->orderBy('id')->select('id', 'settings')->each(function ($e) {
            $s = json_decode($e->settings, true);
            if (($s['loyalty']['card']['stamp'] ?? null) === 'check') {
                $s['loyalty']['card']['stamp'] = 'auto';
                DB::table('establishments')->where('id', $e->id)->update(['settings' => json_encode($s, JSON_UNESCAPED_UNICODE)]);
            }
        });
    }

    public function down(): void {}
};
