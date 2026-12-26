<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الصيانة المنزلية (TAS-3953): مصدر الأمر (store = طلب العميل من المتجر)، وموعد الزيارة، وأمر الضمان المرتبط بالأمر الأصلي.
 * وطلب المتجر يُفتح بلا موظف، فيصير المستلم اختياريًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->string('source', 20)->nullable()->after('kind');
            $t->dateTime('scheduled_at')->nullable()->after('promised_on');
            $t->foreignId('warranty_of_id')->nullable()->after('scheduled_at')->constrained('work_orders')->nullOnDelete();
            $t->index(['establishment_id', 'scheduled_at']);
        });
        Schema::table('work_orders', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropIndex(['establishment_id', 'scheduled_at']);
            $t->dropConstrainedForeignId('warranty_of_id');
            $t->dropColumn(['source', 'scheduled_at']);
        });
    }
};
