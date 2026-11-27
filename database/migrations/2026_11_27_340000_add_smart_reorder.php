<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المورد المفضل للصنف (الطلبيات الذكية تطلب منه، ولو فاضي آخر مورد اشترينا منه)
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('preferred_supplier_id')->nullable()->after('category_id')->constrained('parties')->nullOnDelete();
        });
        // مصدر أمر الشراء: smart = من صفحة الطلبيات الذكية، auto = أنشأه الجدول اليومي
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('source', 10)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('preferred_supplier_id'));
    }
};
