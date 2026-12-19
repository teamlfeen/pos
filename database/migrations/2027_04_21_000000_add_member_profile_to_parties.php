<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ملف عضو النادي (TAS-3620): صورة الوجه للمطابقة عند الاستقبال، والفرع المتاح له، وحالته (محتمل أو مؤكد)،
 * وسجل موافقته على إقرار التنازل وإخلاء المسؤولية بنسخة النص ووقتها والقناة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            $t->string('photo', 120)->nullable();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_lead')->default(false);
        });

        Schema::create('gym_waivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->text('body'); // نسخة النص كما وافق عليها العضو
            $t->string('version', 16); // بصمة النص: تغيّر النص يطلب موافقة جديدة
            $t->string('channel', 12); // portal | reception
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ip', 45)->nullable();
            $t->timestamp('accepted_at');
            $t->timestamps();
            $t->index(['party_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_waivers');
        Schema::table('parties', function (Blueprint $t) {
            $t->dropConstrainedForeignId('branch_id');
            $t->dropColumn(['photo', 'is_lead']);
        });
    }
};
