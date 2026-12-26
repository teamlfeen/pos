<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * توثيق المنشأة وشاراته في المتجر (TAS-2787): نوع الكيان (سجل تجاري أو عمل حر)، ورقم وثيقة العمل الحر، ورابط التوثيق في المركز السعودي للأعمال.
 * التاجر يكتبها فتصير «قيد المراجعة»، وأدمن المنصة يعتمد ما صحّ منها، والمتجر يعرض المعتمد فقط (legal_approved).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->string('legal_type', 12)->default('company')->after('cr_number');
            $t->string('freelance_number', 20)->nullable()->after('legal_type');
            $t->string('sbc_url', 300)->nullable()->after('freelance_number');
            $t->string('legal_status', 12)->default('none')->after('sbc_url');
            $t->json('legal_approved')->nullable()->after('legal_status');
            $t->string('legal_note', 300)->nullable()->after('legal_approved');
            $t->timestamp('legal_submitted_at')->nullable()->after('legal_note');
            $t->timestamp('legal_reviewed_at')->nullable()->after('legal_submitted_at');
            $t->unsignedBigInteger('legal_reviewed_by')->nullable()->after('legal_reviewed_at');
        });

        // الشارات التي كتبها التاجر في تذييل المتجر (TAS-2785) تنتقل إلى بيانات المنشأة وتنتظر الاعتماد
        foreach (DB::table('online_stores')->whereNotNull('design')->get(['establishment_id', 'design']) as $s) {
            $b = json_decode((string) $s->design, true)['footer']['badges'] ?? null;
            $est = DB::table('establishments')->find($s->establishment_id);
            if (! is_array($b) || ! $est) {
                continue;
            }
            $set = [];
            $fl = preg_replace('/\D/', '', (string) ($b['freelance']['number'] ?? ''));
            if (! $est->freelance_number && strlen($fl) >= 6 && strlen($fl) <= 12) {
                $set['freelance_number'] = 'FL-'.$fl;
                $est->cr_number || $set['legal_type'] = 'freelance';
            }
            $url = (string) ($b['sbc']['link'] ?? '');
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (! $est->sbc_url && str_starts_with($url, 'https://') && ($host === 'saudibusiness.gov.sa' || str_ends_with($host, '.saudibusiness.gov.sa'))) {
                $set['sbc_url'] = $url;
            }
            if ($set) {
                DB::table('establishments')->where('id', $est->id)->update($set + ['legal_status' => 'pending', 'legal_submitted_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropColumn(['legal_type', 'freelance_number', 'sbc_url', 'legal_status', 'legal_approved', 'legal_note', 'legal_submitted_at', 'legal_reviewed_at', 'legal_reviewed_by']);
        });
    }
};
