<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // إضافات الصنف (وضع المطعم): مجموعة خيارات (الحجم، الإضافات، بدون…) لها حد أدنى وأعلى، ولكل خيار سعر إضافي
        Schema::create('modifier_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->unsignedTinyInteger('min_select')->default(0); // 0 = اختياري
            $t->unsignedTinyInteger('max_select')->nullable(); // null = بلا حد، 1 = خيار واحد
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['establishment_id', 'is_active']);
        });
        Schema::create('modifier_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->decimal('price', 12, 2)->default(0);
            $t->boolean('is_default')->default(false);
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('product_modifier_group', function (Blueprint $t) {
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $t->primary(['product_id', 'modifier_group_id']);
        });
        // الخيارات المختارة على سطر الفاتورة (نسخة وقت البيع: المجموعة والاسم والسعر)
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->json('modifiers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('modifiers'));
        Schema::dropIfExists('product_modifier_group');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
    }
};
