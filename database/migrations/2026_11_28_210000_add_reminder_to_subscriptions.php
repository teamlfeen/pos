<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تاريخ النهاية الذي أُرسل عنه تنبيه الانتهاء (يتغير مع التجديد فيُرسل تنبيه جديد للفترة التالية)
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('reminded_for')->nullable()->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('reminded_for');
        });
    }
};
