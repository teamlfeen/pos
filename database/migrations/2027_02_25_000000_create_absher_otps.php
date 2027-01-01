<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * التحقق من هوية التاجر برمز أبشر (TAS-3220): كل رسالة رمز صف واحد هو سجل العملية أيضًا
 * (من أرسل، ولأي هوية، ونتيجة أبشر، ومحاولات الإدخال، والنتيجة). الرمز نفسه لا يُحفظ، بل بصمته.
 * ونتيجة التحقق على المنشأة: رقم الهوية الذي تحقق، ومتى، ومن المستخدم الذي أدخل الرمز.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absher_otps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('national_id', 10);
            $t->string('code_hash', 64)->nullable();
            // sent | verified | failed (أخطأ حتى القفل) | expired | error (رفض أبشر أو تعذّر الاتصال)
            $t->string('status', 10)->default('sent');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('mode', 5)->default('live');
            $t->string('provider_tx', 80)->nullable();
            $t->string('error', 200)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'created_at']);
            $t->index(['national_id', 'created_at']);
        });

        Schema::table('establishments', function (Blueprint $t) {
            $t->string('legal_absher_id', 10)->nullable()->after('legal_nafath_data');
            $t->timestamp('legal_absher_at')->nullable()->after('legal_absher_id');
            $t->foreignId('legal_absher_by')->nullable()->after('legal_absher_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('legal_absher_by');
            $t->dropColumn(['legal_absher_id', 'legal_absher_at']);
        });
        Schema::dropIfExists('absher_otps');
    }
};
