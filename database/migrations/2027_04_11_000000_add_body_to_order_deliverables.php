<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BUG-4238: تسليم نصي (محتوى يُنسخ من صفحة الطلب) بجانب الملف والرابط */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_deliverables', function (Blueprint $t) {
            $t->text('body')->nullable()->after('url');
        });
    }

    public function down(): void
    {
        Schema::table('order_deliverables', function (Blueprint $t) {
            $t->dropColumn('body');
        });
    }
};
