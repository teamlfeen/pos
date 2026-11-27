<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // حقول إضافية يعرّفها صاحب المنشأة للأصناف والعملاء والموردين، والقيم JSON على السجل (المفتاح = رقم الحقل)
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 20); // product | customer | supplier
            $table->string('label', 60);
            $table->string('type', 20)->default('text'); // text | number | date | select | checkbox
            $table->json('options')->nullable(); // خيارات القائمة
            $table->boolean('is_required')->default(false);
            $table->boolean('show_in_list')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['establishment_id', 'entity']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->json('custom_fields')->nullable());
        Schema::table('parties', fn (Blueprint $table) => $table->json('custom_fields')->nullable());
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        Schema::dropIfExists('custom_fields');
    }
};
