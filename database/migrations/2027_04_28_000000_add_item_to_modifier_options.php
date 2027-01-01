<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * خيار الإضافة من أصناف المتجر (TAS-3647): item_id صنف البيع الذي يمثله الخيار (نكهة في بكج الميكس…)،
 * فيأخذ اسمه وصورته ويتزامن معه، ويُخفى عند إيقافه. وproduct_id يبقى للخامة التي يخصمها من المخزون.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->foreignId('item_id')->nullable()->after('modifier_group_id')->constrained('products')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_id');
        });
    }
};
