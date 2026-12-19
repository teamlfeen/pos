<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بيئة التجربة للواجهة البرمجية (TAS-3371، المرحلة 6): منشأة تجريبية (is_demo) ببيانات جاهزة لكل منشأة تطلبها،
 * ومفاتيح lf_test_ تعمل عليها، فلا تمس بيانات المنشأة الحقيقية ولا يخرج منها شيء إلى شخص حقيقي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->foreignId('sandbox_of_id')->nullable()->constrained('establishments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sandbox_of_id');
        });
    }
};
