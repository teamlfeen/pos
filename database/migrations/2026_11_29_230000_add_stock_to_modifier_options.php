<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مكوّن الخيار: صنف مخزني يُخصم بالكمية (بوحدته الأساسية) عن كل وحدة مبيعة، مثل «جبن إضافي» ← شريحة جبن
        Schema::table('modifier_options', function (Blueprint $t) {
            $t->foreignId('product_id')->nullable()->after('price')->constrained()->nullOnDelete();
            $t->decimal('quantity', 12, 4)->nullable()->after('product_id');
        });
    }

    public function down(): void
    {
        Schema::table('modifier_options', function (Blueprint $t) {
            $t->dropConstrainedForeignId('product_id');
            $t->dropColumn('quantity');
        });
    }
};
