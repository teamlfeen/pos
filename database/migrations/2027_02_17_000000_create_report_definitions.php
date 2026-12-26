<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** التقارير المخصصة (TAS-3128): تعريف لكل تقرير يضيفه المستخدم بجانب التقارير الأساسية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('description', 300)->nullable();
            $table->string('source', 30);
            $table->json('config'); // columns، grouped، filters، sort، limit، chart
            $table->string('visibility', 10)->default('all'); // all | me
            $table->string('schedule', 10)->nullable(); // daily | weekly | monthly
            $table->json('emails')->nullable();
            $table->date('last_sent_on')->nullable();
            $table->string('based_on', 60)->nullable(); // مفتاح التقرير الأساسي المنسوخ منه
            $table->timestamps();
            $table->index(['establishment_id', 'schedule']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_definitions');
    }
};
