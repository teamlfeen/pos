<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** التذكير الأخير يوم نهاية التجربة المجانية (TAS-3778)، مرة واحدة لكل تاريخ انتهاء كما في reminded_for */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', fn (Blueprint $t) => $t->timestamp('last_call_for')->nullable()->after('reminded_for'));
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('last_call_for'));
    }
};
