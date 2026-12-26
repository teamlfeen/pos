<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المنيو الإلكتروني للبقالة والسوبرماركت (TAS-2970):
 * المسببات الحساسية، والقيمة الغذائية، والحجم أو الوزن الصافي وعدد العبوة، وخطوة الكمية وحدّاها،
 * وفيديو واحد للصنف (دقيقة على الأكثر) بصورة غلافه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('allergens')->nullable();
            $table->json('nutrition')->nullable();
            $table->decimal('net_amount', 12, 3)->nullable(); // 500 (غ)، 1 (لتر)
            $table->string('net_unit', 4)->nullable(); // Product::NET_UNITS
            $table->unsignedSmallInteger('pack_count')->nullable(); // كرتون 12
            $table->decimal('order_step', 12, 3)->nullable(); // خطوة الكمية في المنيو (0.25 كغ)
            $table->decimal('order_min', 12, 3)->nullable();
            $table->decimal('order_max', 12, 3)->nullable();
            $table->string('video_path', 120)->nullable();
            $table->string('video_poster', 120)->nullable();
            $table->unsignedSmallInteger('video_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['allergens', 'nutrition', 'net_amount', 'net_unit', 'pack_count', 'order_step', 'order_min', 'order_max', 'video_path', 'video_poster', 'video_seconds']);
        });
    }
};
