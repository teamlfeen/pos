<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// تصميم بطاقة الهدية حسب النشاط (TAS-3283): مفتاح من App\Support\GiftCardArt::DESIGNS يُحفظ عند الإصدار،
// والبطاقات القديمة (null) تأخذ تصميم منشأتها المقترح
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->string('design', 20)->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', fn (Blueprint $table) => $table->dropColumn('design'));
    }
};
