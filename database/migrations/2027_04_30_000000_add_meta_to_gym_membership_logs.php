<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سطر السجل الذي يولّده النظام (TAS-3622): يُحفظ قالبه وقيمه في meta ويُترجم عند العرض بلغة العارض،
 * بدل نص مترجم بلغة المنفّذ وقت الإجراء. الأسطر القديمة تُحوَّل من نصها العربي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_membership_logs', function (Blueprint $t) {
            $t->json('meta')->nullable()->after('note');
        });

        $rows = DB::table('gym_membership_logs')->whereIn('action', ['perk_used', 'pt_used', 'pt_returned'])->whereNotNull('note')->get(['id', 'action', 'note', 'gym_membership_id']);
        foreach ($rows as $r) {
            $meta = null;
            if ($r->action === 'perk_used' && preg_match('/^(.*) \((\d+) (?:من|of) (\d+)\)$/u', $r->note, $x)) {
                $perks = (array) json_decode((string) DB::table('gym_memberships')->where('id', $r->gym_membership_id)->value('perks'), true);
                $key = collect($perks)->search(fn ($p) => in_array($x[1], [$p['name'] ?? null, $p['name_en'] ?? null], true));
                $meta = ['t' => ':name (:a من :b)', 'perk' => $key === false ? null : $key, 'name' => $x[1], 'a' => (int) $x[2], 'b' => (int) $x[3]];
            } elseif ($r->action === 'pt_used' && preg_match('/^(?:موعد|Appointment) (\S+)$/u', $r->note, $x)) {
                $meta = ['t' => 'موعد :n', 'n' => $x[1]];
            } elseif ($r->action === 'pt_returned' && preg_match('/^(?:إلغاء الموعد (\S+)|Appointment (\S+) cancelled)$/u', $r->note, $x)) {
                $meta = ['t' => 'إلغاء الموعد :n', 'n' => $x[1] !== '' ? $x[1] : $x[2]];
            }
            if ($meta) {
                DB::table('gym_membership_logs')->where('id', $r->id)->update(['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE), 'note' => null]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('gym_membership_logs', function (Blueprint $t) {
            $t->dropColumn('meta');
        });
    }
};
