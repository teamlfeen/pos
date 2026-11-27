<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_recall_contacts', function (Blueprint $table) {
            // إشعار الدائن الذي أُرجعت به القطعة (يُربط تلقائيًا عند المرتجع)
            $table->foreignId('credit_note_id')->nullable()->after('note')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_recall_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_note_id');
        });
    }
};
