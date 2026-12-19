<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المتجر الاحترافي: تصميم الرئيسية، ودخول العميل برمز الجوال، ومواصفات الصنف ومعرض صوره */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $t) {
            $t->json('design')->nullable(); // ترتيب أقسام الرئيسية وظهورها، والبنرات، وشريط الإعلان، والأصناف المميزة
            $t->boolean('require_login')->default(true); // إتمام الطلب بحساب عميل (رمز تحقق على الجوال)
        });
        Schema::table('products', function (Blueprint $t) {
            $t->json('specs')->nullable(); // [{label, value}] تظهر في صفحة المنتج
            $t->json('gallery')->nullable(); // صور إضافية لصفحة المنتج (مسارات على القرص)
        });
        Schema::create('store_login_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('phone', 20);
            $t->string('code_hash', 64);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_login_codes');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['specs', 'gallery']));
        Schema::table('online_stores', fn (Blueprint $t) => $t->dropColumn(['design', 'require_login']));
    }
};
