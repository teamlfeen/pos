<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * البدائل والمنتجات المشابهة لكل الأنشطة، وبيانات الدواء للصيدلية، ووصفة زيارة المجمع الطبي (TAS-2980).
 * - product_relations: بديل ومشابه (في الاتجاهين) ومكمل (من الصنف إلى ما يُشترى معه).
 * - products.drug_*: المادة الفعالة والتركيز والشكل والشركة ورقم التسجيل في هيئة الغذاء والدواء، وrx_required = يُصرف بوصفة.
 *   drug_key = المادة الفعالة والتركيز بصيغة موحدة، والأصناف المتطابقة فيه بدائل جنيسة لبعضها.
 * - medical_visit_drugs: أدوية الوصفة في زيارة المجمع الطبي، وتُصرف من نقطة البيع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_relations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('related_id')->constrained('products')->cascadeOnDelete();
            $t->string('kind', 12); // alternative | similar | complement
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['product_id', 'related_id', 'kind']);
            $t->index('related_id');
        });

        Schema::table('products', function (Blueprint $t) {
            $t->string('drug_ingredient', 190)->nullable();
            $t->string('drug_strength', 40)->nullable();
            $t->string('drug_form', 20)->nullable();
            $t->string('drug_maker', 120)->nullable();
            $t->string('sfda_no', 40)->nullable();
            $t->boolean('rx_required')->default(false);
            $t->string('drug_key', 240)->nullable();
            $t->index(['establishment_id', 'drug_key']);
        });

        Schema::create('medical_visit_drugs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('medical_visit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 190);
            $t->string('dose', 60)->nullable();
            $t->string('frequency', 60)->nullable();
            $t->unsignedSmallInteger('days')->nullable();
            $t->decimal('quantity', 10, 3)->default(1);
            $t->string('note', 300)->nullable();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete(); // فاتورة الصرف
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_visit_drugs');
        Schema::table('products', function (Blueprint $t) {
            $t->dropIndex(['establishment_id', 'drug_key']);
            $t->dropColumn(['drug_ingredient', 'drug_strength', 'drug_form', 'drug_maker', 'sfda_no', 'rx_required', 'drug_key']);
        });
        Schema::dropIfExists('product_relations');
    }
};
