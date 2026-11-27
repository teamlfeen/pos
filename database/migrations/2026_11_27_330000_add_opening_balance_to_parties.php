<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            // الرصيد الافتتاحي عند الانتقال من نظام سابق: موجب = مستحق لنا (عليه)، سالب = مستحق له (علينا)
            $t->decimal('opening_balance', 14, 2)->default(0)->after('balance');
            $t->date('opening_balance_on')->nullable()->after('opening_balance');
            $t->date('birth_date')->nullable()->after('email'); // تهنئة وعروض عيد الميلاد
            $t->string('national_id', 20)->nullable()->after('birth_date'); // الهوية/الإقامة للفرد
        });
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn(['opening_balance', 'opening_balance_on', 'birth_date', 'national_id']));
    }
};
