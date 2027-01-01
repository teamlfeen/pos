<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TAS-2851: سجل نداءات بوابة دفع لفين (بلا أجسام ولا أسرار): للمتابعة مع فريق لفين برقم Request-Id */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lfeen_payment_calls', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 8);
            $table->string('method', 8);
            $table->string('path', 190);
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('code', 64)->nullable();
            $table->string('request_id', 100)->nullable()->index();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lfeen_payment_calls');
    }
};
