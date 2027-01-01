<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طلب المنيو من عميل داخل بحسابه (TAS-3157): يُربط بسجل العميل فتظهر طلباته في «حسابي» وتُحسب نقاطه */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('table_requests', function (Blueprint $table) {
            $table->foreignId('party_id')->nullable()->after('dining_table_id')->constrained('parties')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('table_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('party_id');
        });
    }
};
