<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * النشاط الرئيسي للمنشأة (TAS-2735): نشاط واحد رئيسي، والباقي فرعية. المنشآت الحالية: النشاط الفعّال المطابق
 * لـ business_mode/business_kind، وإلا أول نشاط فعّال من الفئة، وإلا أول نشاط فعّال، وإلا أقدم نشاط.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $t) {
            $t->boolean('is_primary')->default(false)->after('is_active');
        });

        foreach (DB::table('establishments')->get(['id', 'business_mode', 'business_kind']) as $e) {
            $acts = DB::table('activities')->where('establishment_id', $e->id)->orderBy('id')->get(['id', 'mode', 'kind', 'is_active']);
            $mode = $e->business_mode ?: 'retail';
            $primary = $acts->first(fn ($a) => $a->is_active && $a->mode === $mode && $a->kind === $e->business_kind)
                ?? $acts->first(fn ($a) => $a->is_active && $a->mode === $mode)
                ?? $acts->first(fn ($a) => $a->is_active)
                ?? $acts->first();
            if ($primary) {
                DB::table('activities')->where('id', $primary->id)->update(['is_primary' => true, 'is_active' => true]);
                DB::table('establishments')->where('id', $e->id)->update(['business_mode' => $primary->mode, 'business_kind' => $primary->kind]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $t) => $t->dropColumn('is_primary'));
    }
};
