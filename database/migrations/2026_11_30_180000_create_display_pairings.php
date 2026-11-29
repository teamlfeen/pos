<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ربط شاشة العميل بجهاز آخر (طلب حسن): نقطة البيع تعرض رمز QR، والجهاز الآخر يمسحه فيظهر عليه رقم،
 * والكاشير يختار الرقم نفسه من ثلاثة أرقام، فتصير الشاشة الأخرى شاشة عميل لهذا الصندوق.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_pairings', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('token', 40)->unique();            // في رمز QR (صالح دقائق قليلة)
            $t->string('secret', 48)->nullable()->unique(); // رابط الشاشة بعد الربط (لا يظهر إلا للجهاز الذي مسح الرمز)
            $t->unsignedTinyInteger('code')->nullable();   // الرقم الظاهر على الجهاز الآخر
            $t->json('choices')->nullable();               // الأرقام الثلاثة على نقطة البيع
            $t->string('status', 10)->default('pending');  // pending | scanned | paired | revoked
            $t->string('device', 120)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('paired_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->index(['cash_register_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_pairings');
    }
};
