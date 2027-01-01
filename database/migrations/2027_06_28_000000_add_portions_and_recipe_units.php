<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * التصنيع على مراحل (TAS-4024): المُحضَّر (كيكة كبيرة، عجينة) يُقسَّم إلى portions حصة، فيُحفظ رصيده بالحصة (products.unit = قطعة)
     * والوحدة الكاملة batch_unit (كيكة) وحدةً من product_units بمعامل عدد الحصص. ومكوّن الوصفة يُكتب بأي وحدة من وحداته:
     * unit_qty بالوحدة المختارة unit_name ومعاملها unit_factor لكل وصفة كاملة، وquantity لكل وحدة مخزون من الصنف كما كانت.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('portions', 10, 3)->nullable()->after('prep_minutes');
            $table->string('batch_unit', 40)->nullable()->after('portions');
        });
        Schema::table('product_components', function (Blueprint $table) {
            $table->decimal('unit_qty', 14, 4)->nullable();
            $table->string('unit_name', 40)->nullable();
            $table->decimal('unit_factor', 16, 6)->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('product_components', function (Blueprint $table) {
            $table->dropColumn(['unit_qty', 'unit_name', 'unit_factor']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['portions', 'batch_unit']);
        });
    }
};
