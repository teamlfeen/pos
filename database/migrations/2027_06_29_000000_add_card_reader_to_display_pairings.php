<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // قارئ البطاقات في جهاز شاشة العميل (TAS-4036): تطبيق الموظف يبلّغ عن نير باي وNFC فيه (on جاهز، off مطفأ، none لا يدعم)
    public function up(): void
    {
        Schema::table('display_pairings', function (Blueprint $table) {
            $table->string('card_reader', 8)->nullable()->after('device');
        });
    }

    public function down(): void
    {
        Schema::table('display_pairings', function (Blueprint $table) {
            $table->dropColumn('card_reader');
        });
    }
};
