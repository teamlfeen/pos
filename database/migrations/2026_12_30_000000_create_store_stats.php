<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** إحصاءات زيارات المتجر الإلكتروني (TAS-2885): تجميع يومي لكل مقياس وبُعده، بلا بيانات شخصية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('metric', 24);
            $table->string('dim', 120)->default('');
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['online_store_id', 'day', 'metric', 'dim']);
            $table->index(['online_store_id', 'metric', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_stats');
    }
};
