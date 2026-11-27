<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الأصناف المجمعة (طقم / باقة): products.type = bundle بدون مخزون خاص، مكوناته من product_components،
 * والبيع يخصم المكونات. السطر يحفظ نسخة المكونات وقت البيع عشان المرتجع يرجّعها حتى لو تغيّرت الوصفة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->json('components')->nullable());
    }

    public function down(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('components'));
    }
};
