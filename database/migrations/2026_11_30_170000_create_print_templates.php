<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قوالب الطباعة: يصنعها العميل لكل نوع (A4، حراري 80، حراري 58)، والقالب الافتراضي لكل صندوق (جهاز).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_templates', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('format', 4); // a4 | 80 | 58
            $t->json('options');
            $t->timestamps();
            $t->index(['establishment_id', 'format']);
        });
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->foreignId('print_template_id')->nullable()->after('printer_type')->constrained('print_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('print_template_id');
        });
        Schema::dropIfExists('print_templates');
    }
};
