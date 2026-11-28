<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * رمز العميل/المورد يولّده النظام دائمًا (C-0001 / S-0001)، ورمز النظام السابق يُحفظ في legacy_code للبحث والمطابقة عند الاستيراد.
 * ويُعطى كل طرف بلا رمز رمزه الآن بالترتيب.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->string('legacy_code', 50)->nullable()->after('code');
            $table->string('gender', 10)->nullable()->after('birth_date');
            $table->index(['establishment_id', 'legacy_code']);
        });

        $missing = DB::table('parties')->where(fn ($q) => $q->whereNull('code')->orWhere('code', ''))->orderBy('id')->get(['id', 'establishment_id', 'is_customer', 'is_supplier']);
        foreach ($missing as $p) {
            $prefix = $p->is_supplier && ! $p->is_customer ? 'S-' : 'C-';
            $n = DB::table('parties')->where('establishment_id', $p->establishment_id)->where('code', 'like', $prefix.'%')->count() + 1;
            do {
                $code = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
            } while (DB::table('parties')->where('establishment_id', $p->establishment_id)->where('code', $code)->exists());
            DB::table('parties')->where('id', $p->id)->update(['code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->dropIndex(['establishment_id', 'legacy_code']);
            $table->dropColumn(['legacy_code', 'gender']);
        });
    }
};
