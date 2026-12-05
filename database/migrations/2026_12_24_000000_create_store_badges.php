<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * شارات ذيل المتجر يصممها التاجر (TAS-2962): شارة بصورة ونص ورابط اختياري، مرتبة وتُخفى (store_badges).
 * والعلامات التجارية التي يبيعها: شعار واسم إنجليزي وظهور وترتيب في المتجر (brands).
 * شارات التوثيق المعتمدة من المنصة تبقى منفصلة في establishments.legal_approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('image')->nullable();
            $table->string('title', 60);
            $table->string('title_en', 60)->nullable();
            $table->string('subtitle', 80)->nullable();
            $table->string('subtitle_en', 80)->nullable();
            $table->string('link', 300)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->index(['online_store_id', 'sort']);
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->string('name_en', 100)->nullable()->after('name');
            $table->string('logo')->nullable()->after('name_en');
            $table->boolean('in_store')->default(true)->after('logo');
            $table->unsignedSmallInteger('sort')->default(0)->after('in_store');
        });
    }

    public function down(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn(['name_en', 'logo', 'in_store', 'sort']));
        Schema::dropIfExists('store_badges');
    }
};
