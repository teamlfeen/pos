<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحات يكتبها التاجر لمتجره (TAS-2785): «من نحن»، و«الأسئلة الشائعة»… تظهر على /s/{slug}/page/{page}
 * ويُربط بها من روابط التذييل (online_stores.design.footer.groups)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('title', 120);
            $table->string('title_en', 120)->nullable();
            $table->text('body');
            $table->text('body_en')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['online_store_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_pages');
    }
};
