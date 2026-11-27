<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * متغيرات الصنف (لون/مقاس…): الصنف الأب قالب له خيارات (has_variants) وما يُباع ولا يُخزَّن،
 * وكل متغير صنف كامل (رمز وباركود وسعر وتكلفة ومخزون) مربوط بالأب وقيمه في variant_values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('has_variants')->default(false)->after('type');
            $t->json('variant_options')->nullable()->after('has_variants');
            $t->foreignId('parent_id')->nullable()->after('variant_options')->constrained('products')->cascadeOnDelete();
            $t->json('variant_values')->nullable()->after('parent_id');
            $t->unsignedSmallInteger('variant_sort')->default(0)->after('variant_values');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parent_id');
            $t->dropColumn(['has_variants', 'variant_options', 'variant_values', 'variant_sort']);
        });
    }
};
