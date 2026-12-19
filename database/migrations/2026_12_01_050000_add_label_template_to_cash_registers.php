<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قالب ملصقات الباركود الافتراضي لكل جهاز (صندوق). القوالب نفسها في print_templates بالمستند label (LabelTemplates).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->foreignId('label_template_id')->nullable()->after('print_template_id')->constrained('print_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('label_template_id');
        });
    }
};
