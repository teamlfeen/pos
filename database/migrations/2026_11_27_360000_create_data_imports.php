<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // استيراد الأصناف/العملاء/الموردين من CSV أو Excel: الملف محفوظ كصفوف + الربط + نتيجة كل صف
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 20);
            $table->string('type', 20); // products | customers | suppliers
            $table->string('file_name', 190);
            $table->string('status', 20)->default('draft'); // draft | completed
            $table->string('mode', 20)->default('create'); // create | upsert
            $table->json('options')->nullable(); // mapping[col]=field، location_id
            $table->json('headers');
            $table->json('rows');
            $table->json('results')->nullable(); // [row => [action, messages, id]]
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_imports');
    }
};
