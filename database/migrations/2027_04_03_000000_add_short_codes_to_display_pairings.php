<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ربط شاشة العميل بكود قصير (TAS-3406) من الرابط الموحد /cs بدل مسح رمز QR:
 * origin=screen: الشاشة تعرض كودًا يكتبه الكاشير في نقطة البيع (لا صندوق لها حتى يُكتب الكود).
 * origin=pos: نقطة البيع تعرض كود الصندوق، فيُكتب على الشاشة ويصل طلب ربط يوافق عليه الكاشير برقم التحقق.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_pairings', function (Blueprint $t) {
            $t->foreignId('cash_register_id')->nullable()->change();
            $t->string('origin', 8)->default('pos')->after('cash_register_id');
            $t->string('short_code', 8)->nullable()->after('token');
            $t->index(['short_code', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('display_pairings', function (Blueprint $t) {
            $t->dropIndex(['short_code', 'status']);
            $t->dropColumn(['origin', 'short_code']);
        });
    }
};
