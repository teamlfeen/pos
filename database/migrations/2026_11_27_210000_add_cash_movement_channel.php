<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** قناة الحركة: app = تحصيل ميداني من تطبيق الموظفين (لتقرير المحصّلين و«تحصيلاتي»)، null = من الصندوق/النظام */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->string('channel', 10)->nullable()->after('category'));
        DB::table('cash_movements')->where('category', 'customer_payment')->where('description', 'like', 'تحصيل %')->update(['channel' => 'app']);
    }

    public function down(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->dropColumn('channel'));
    }
};
