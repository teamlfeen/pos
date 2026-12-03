<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// المنشأة لدى بوابة دفع لفين (TAS-2851 المرحلة 2): سجل لكل منشأة في كل بيئة (المحاكي والتجربة والإنتاج لكل منها mer_ مختلف)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lfeen_pay_merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10);
            $table->string('merchant_id', 64)->nullable();
            $table->string('reference', 64);
            $table->string('status', 30)->nullable();
            $table->json('capabilities')->nullable();
            $table->json('limits')->nullable();
            $table->json('requirements')->nullable();
            $table->json('documents')->nullable();
            $table->json('return_domains')->nullable();
            // بصمة كل حقل أُرسل، فالمزامنة ترسل المتغير فقط (لا يُحفظ الآيبان نفسه هنا)
            $table->json('sent')->nullable();
            $table->string('iban_last4', 4)->nullable();
            $table->json('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'mode']);
            $table->unique(['mode', 'merchant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lfeen_pay_merchants');
    }
};
