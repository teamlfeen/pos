<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الرمز صار يولّده النظام: أي رمز كُتب يدويًا أو جاء من استيراد سابق (ليس بصيغة C-0001 / S-0001)
 * ينتقل إلى legacy_code (للبحث والمطابقة)، ويأخذ الطرف رمزًا جديدًا بالترتيب.
 */
return new class extends Migration
{
    public function up(): void
    {
        $typed = DB::table('parties')->whereNotNull('code')->orderBy('id')->get(['id', 'establishment_id', 'code', 'legacy_code', 'is_customer', 'is_supplier'])
            ->reject(fn ($p) => preg_match('/^[CS]-[A-Z0-9]+$/', $p->code));
        foreach ($typed as $p) {
            $prefix = $p->is_supplier && ! $p->is_customer ? 'S-' : 'C-';
            $n = DB::table('parties')->where('establishment_id', $p->establishment_id)->where('code', 'like', $prefix.'%')->count() + 1;
            do {
                $code = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
            } while (DB::table('parties')->where('establishment_id', $p->establishment_id)->where('code', $code)->exists());
            DB::table('parties')->where('id', $p->id)->update(['code' => $code, 'legacy_code' => $p->legacy_code ?: mb_substr($p->code, 0, 50)]);
        }
    }

    public function down(): void {}
};
