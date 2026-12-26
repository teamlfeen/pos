<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// طلب نقطة البيع الذي لم يكتمل دفعه (TAS-3279): يبقى مسودة «لم يتم الدفع» حتى يكمل الكاشير دفعها أو يحذفها.
// draft_closed_at = أُغلقت المسودة، وdraft_invoice_id = فاتورتها حين دُفعت بطريقة أخرى (null مع الإغلاق = حُذفت)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->timestamp('draft_closed_at')->nullable()->after('cancelled_at');
            $table->foreignId('draft_invoice_id')->nullable()->after('draft_closed_at')->constrained('invoices')->nullOnDelete();
        });
        // ما أُلغي أو انتهى قبل اليوم السابق لا يعود مسودات: يبقى ما يذكره الكاشير فقط
        DB::table('pay_requests')->whereNull('invoice_id')->whereNotNull('cash_register_id')
            ->where(fn ($q) => $q->where('status', '!=', 'open')->orWhere('expires_at', '<=', now()))
            ->where('updated_at', '<', now()->subDay())->update(['draft_closed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('draft_invoice_id');
            $table->dropColumn('draft_closed_at');
        });
    }
};
