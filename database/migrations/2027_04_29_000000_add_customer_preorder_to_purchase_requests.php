<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الطلب المسبق من الكاشير (TAS-3661): صنف غير متوفر يطلبه الكاشير من نقطة البيع، لعميل أو لتغذية المستودع.
     * يبقى طلب شراء داخليًا بمساره نفسه (اعتماد ← أمر شراء من المورد، أو طلب تحويل من فرع)، ويُضاف إليه السبب والعميل، وحالات «طُلب من فرع» و«وصل» و«سُلّم للعميل».
     */
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $t) {
            $t->string('reason', 10)->default('restock')->after('priority'); // restock|customer
            $t->foreignId('party_id')->nullable()->after('reason')->constrained('parties')->nullOnDelete();
            $t->string('customer_name', 120)->nullable()->after('party_id');
            $t->string('customer_phone', 20)->nullable()->after('customer_name');
            $t->foreignId('cash_register_id')->nullable()->after('customer_phone')->constrained('cash_registers')->nullOnDelete();
            $t->foreignId('transfer_request_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete(); // التوفير من فرع آخر
            $t->timestamp('arrived_at')->nullable()->after('transfer_request_id');
            $t->timestamp('customer_notified_at')->nullable()->after('arrived_at');
            $t->string('notify_channel', 10)->nullable()->after('customer_notified_at'); // wallet|sms|failed
            $t->timestamp('delivered_at')->nullable()->after('notify_channel');
            $t->index(['establishment_id', 'reason', 'status']);
        });
        // عربون الطلب المسبق يقبضه من يملك الصلاحية (المحاسبة مثلًا) لا الكاشير بالضرورة، ويُخصم عند الاستلام في نقطة البيع
        Schema::table('customer_deposits', function (Blueprint $t) {
            $t->foreignId('purchase_request_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_deposits', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_request_id'));
        Schema::table('purchase_requests', function (Blueprint $t) {
            $t->dropIndex(['establishment_id', 'reason', 'status']);
            $t->dropConstrainedForeignId('transfer_request_id');
            $t->dropConstrainedForeignId('party_id');
            $t->dropConstrainedForeignId('cash_register_id');
            $t->dropColumn(['reason', 'customer_name', 'customer_phone', 'arrived_at', 'customer_notified_at', 'notify_channel', 'delivered_at']);
        });
    }
};
