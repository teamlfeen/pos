<?php

use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use Illuminate\Database\Migrations\Migration;

/** حسابات الشبكة المضافة بلا جهاز: «شبكة يدوية» لكل فرع بلا جهاز مفعّل، فيظهر زر «شبكة» في نقطة البيع */
return new class extends Migration
{
    public function up(): void
    {
        FinancialAccount::where('type', 'network')->where('is_active', true)->orderBy('id')->each(fn ($a) => PaymentTerminal::ensureManualFor($a));
    }

    public function down(): void {}
};
