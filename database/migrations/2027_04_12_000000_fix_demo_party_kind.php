<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * BUG-4323: زارع حسابات المعاينة أنشأ عملاءه بنوع «person» وليس من Party::KINDS، فتنهار قائمة العملاء وملف العميل.
 * النوع الصحيح للعميل الفرد «individual».
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('parties')->whereNotIn('kind', ['individual', 'company'])->update(['kind' => 'individual']);
    }

    public function down(): void
    {
        // لا رجوع: القيمة القديمة لم تكن صالحة
    }
};
