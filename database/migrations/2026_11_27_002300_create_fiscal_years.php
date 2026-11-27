<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // السنوات المالية المقفلة: قيد الإقفال ينقل صافي الإيرادات والمصروفات للأرباح المحتجزة
        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status', 20)->default('closed'); // closed
            $t->decimal('revenue', 16, 2)->default(0);
            $t->decimal('expenses', 16, 2)->default(0);
            $t->decimal('net_profit', 16, 2)->default(0);
            $t->date('previous_lock')->nullable(); // تاريخ الإقفال قبلها (يرجع له لو انفتحت)
            $t->string('notes', 500)->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_years');
    }
};
