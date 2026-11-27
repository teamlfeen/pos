<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // التحويل على مرحلتين: إرسال (سند صرف من المصدر) ثم استلام (سند استلام في الوجهة)
    public function up(): void
    {
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->string('receipt_number', 30)->nullable()->after('number');
            $table->text('notes')->nullable();
            $table->text('receive_notes')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['receipt_number', 'notes', 'receive_notes', 'cancelled_at']);
        });
    }
};
