<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قاعدة الاسترجاع لكل صنف (TAS-3606): null = حسب سياسة المنشأة، وnone = لا يُسترجع ولا يُستبدل (طعام طازج، عطر مفتوح)،
 * وdays = ضمان استرجاع خاص بالصنف خلال return_days من الشراء (حلى بضمان الرضا) ولو كانت المنشأة لا تقبل المرتجع عمومًا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('return_rule', 10)->nullable()->after('warranty_terms');
            $table->unsignedSmallInteger('return_days')->nullable()->after('return_rule');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['return_rule', 'return_days']);
        });
    }
};
