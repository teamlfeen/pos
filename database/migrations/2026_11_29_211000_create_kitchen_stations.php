<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أقسام المطبخ (المشويات، المشروبات…): كل تصنيف في القائمة يُرسل إلى قسمه، فتصل كل تذكرة إلى شاشة القسم وطابعته
        Schema::create('kitchen_stations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::table('categories', function (Blueprint $t) {
            $t->foreignId('kitchen_station_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('skip_kitchen')->default(false); // أصناف جاهزة لا تحتاج المطبخ (المياه، المشروبات المعلبة)
        });
        Schema::table('kitchen_tickets', function (Blueprint $t) {
            $t->foreignId('kitchen_station_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kitchen_tickets', fn (Blueprint $t) => $t->dropConstrainedForeignId('kitchen_station_id'));
        Schema::table('categories', function (Blueprint $t) {
            $t->dropConstrainedForeignId('kitchen_station_id');
            $t->dropColumn('skip_kitchen');
        });
        Schema::dropIfExists('kitchen_stations');
    }
};
