<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // البنرات الإعلانية (TAS-2838): بنر في مكان يختاره التاجر (الرئيسية، أعلى قسم، بين المنتجات، صفحة المنتج، السلة) يروّج لمنتج أو قسم أو عرض أو صفحة أو رابط
        Schema::create('store_banners', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80); // اسم داخلي للتاجر
            $table->string('placement', 20); // StoreBanner::PLACEMENTS
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete(); // القسم الذي يظهر فيه (null = كل الأقسام)
            $table->unsignedTinyInteger('after_row')->default(2); // بين المنتجات: بعد الصف N
            $table->string('target_type', 12)->default('none'); // StoreBanner::TARGETS
            $table->unsignedBigInteger('target_id')->nullable(); // المنتج أو القسم أو العرض أو الصفحة
            $table->string('target_url', 300)->nullable();
            $table->string('image', 120);
            $table->string('image_mobile', 120)->nullable(); // بلا صورة جوال تُستعمل صورة سطح المكتب
            $table->string('title', 80)->nullable();
            $table->string('title_en', 80)->nullable();
            $table->string('subtitle', 140)->nullable();
            $table->string('subtitle_en', 140)->nullable();
            $table->string('button', 30)->nullable();
            $table->string('button_en', 30)->nullable();
            $table->string('starts_at', 16)->nullable(); // Y-m-d H:i بتوقيت الرياض
            $table->string('ends_at', 16)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
            $table->index(['online_store_id', 'placement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_banners');
    }
};
