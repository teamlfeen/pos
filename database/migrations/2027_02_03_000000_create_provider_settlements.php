<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// تسويات تابي وتمارا لحساب المنصة (TAS-3089): ما وصل المنصة فعلًا من المزود، ومطابقته مع دفعات المتاجر،
// فلا يُتاح للتاجر مبلغ دفعة بالتقسيط قبل أن يصلنا من المزود
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_settlements', function (Blueprint $table) {
            $table->id();
            // tabby | tamara
            $table->string('provider', 10);
            // رقم كشف المزود (Statement #) أو اسم الملف
            $table->string('reference', 80);
            $table->date('paid_on')->nullable();
            // الصافي المحوَّل إلى حساب المنصة، وأجزاؤه كما في التقرير
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('fees', 14, 2)->default(0);
            $table->decimal('refunds', 14, 2)->default(0);
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('matched')->default(0);
            // أسطر لا تطابق دفعة لدينا {id, ref, type, amount}
            $table->json('unmatched')->nullable();
            $table->string('file_name', 190)->nullable();
            $table->foreignId('platform_admin_id')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'reference']);
        });

        Schema::table('online_payments', function (Blueprint $table) {
            // اكتمال الطلب (بداية مدة الحجز للتاجر)، ووصول المبلغ من المزود، وما خصمه المزود منه
            $table->timestamp('released_at')->nullable();
            $table->timestamp('provider_settled_at')->nullable();
            $table->foreignId('provider_settlement_id')->nullable()->index();
            $table->decimal('provider_fee', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex(['provider_settlement_id']);
            $table->dropColumn(['released_at', 'provider_settled_at', 'provider_settlement_id', 'provider_fee']);
        });
        Schema::dropIfExists('provider_settlements');
    }
};
