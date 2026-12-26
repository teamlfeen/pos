<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** إحصاءات النوافذ المنبثقة لكل يوم (TAS-2976): الظهور، والنقر على الزر، والتحويل (نسخ الكود أو الاشتراك أو التسجيل) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_popup_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('popup', 8);
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('converts')->default(0);
            $table->unique(['online_store_id', 'popup', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_popup_stats');
    }
};
