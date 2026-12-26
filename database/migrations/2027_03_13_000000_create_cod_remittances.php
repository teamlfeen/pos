<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 7: تسوية التجار.
// cod_remittances: كشف تسوية لتاجر يجمع شحناته المنتهية (المسلّمة والمرتجعة) غير المسوّاة: المحصَّل منه عند التسليم، ورسوم شحنها
// على المرسِل، والصافي (موجب = للتاجر، وسالب = عليه). draft ثم paid بالحساب المالي والمرجع، وقيده في الدفاتر عند الدفع.
// shipments.remittance_id: الكشف الذي سُوِّيت فيه الشحنة (لا تدخل كشفًا آخر).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_remittances', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('shipments_count')->default(0);
            $table->decimal('collected', 14, 2)->default(0);
            $table->decimal('fees', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->string('status', 10)->default('draft');
            $table->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 60)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['establishment_id', 'party_id', 'status']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('remittance_id')->nullable()->after('online_order_id')->constrained('cod_remittances')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remittance_id');
        });
        Schema::dropIfExists('cod_remittances');
    }
};
