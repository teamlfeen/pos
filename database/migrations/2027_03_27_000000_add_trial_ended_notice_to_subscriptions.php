<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// إشعار انتهاء التجربة المجانية (TAS-3386): مرة واحدة لكل تاريخ نهاية، كما reminded_for للتذكير قبلها
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('ended_notified_for')->nullable()->after('reminded_for');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('ended_notified_for'));
    }
};
