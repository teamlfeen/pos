<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحة المنتجات (TAS-3752):
 * - قنوات العرض: products.hidden_channels قائمة القنوات المخفي عنها الصنف (pos، store، menu)، وnull = يظهر في كلها،
 *   فلا تتغير الأصناف القائمة.
 * - سجل المنتج: كل إنشاء وتعديل وتكرار وتغيير جماعي بالحقول التي تغيرت (قبل وبعد) ومن غيّرها، للوحة «تتبع المنتج».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('hidden_channels')->nullable();
        });
        Schema::create('product_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20); // created | updated | duplicated | bulk
            $table->json('changes')->nullable(); // {field: [before, after]}
            $table->string('note', 190)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_logs');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('hidden_channels');
        });
    }
};
