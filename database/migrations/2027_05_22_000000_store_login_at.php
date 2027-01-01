<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * وقت التحقق من جوال العميل (TAS-3778): start = قبل صفحة إتمام الطلب كما كان،
 * وconfirm = يرى العميل الشحن والدفع أولًا ويصله الرمز عند «تأكيد الطلب».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->string('login_at', 10)->default('start')->after('require_login');
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn('login_at');
        });
    }
};
