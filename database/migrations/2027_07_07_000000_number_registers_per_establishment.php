<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * رقم فاتورة المبيعات، متصلًا ودون اتصال، صار أرقامًا فقط بلا بادئة ولا رمز فرع: <رقم الصندوق>-000001 (BUG-5335، طلب حسن 01/01).
 * لذلك صار رقم الصندوق فريدًا في المنشأة لا في الفرع. الأرقام السابقة تُمسح فيأخذ كل صندوق رقمه من جديد عند أول حجز،
 * والأرقام المحجوزة بالشكل السابق ولم تُستخدم يأخذ الجهاز بدلها أرقامًا بالشكل الجديد.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('offline_invoice_numbers')->whereNull('invoice_id')->delete();
        DB::table('cash_registers')->update(['invoice_no' => null]);
    }

    public function down(): void
    {
    }
};
