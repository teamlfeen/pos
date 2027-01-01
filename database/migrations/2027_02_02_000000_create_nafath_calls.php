<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// سجل الاتصال بنفاذ (TAS-3073): كل نداء ونتيجته ومساره (عبر خادم لفين المسجَّل أو مباشر)، بلا أرقام هوية ولا مفاتيح
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nafath_calls', function (Blueprint $table) {
            $table->id();
            // request | status | jwk | other
            $table->string('action', 10);
            // proxy | direct
            $table->string('via', 8);
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('error', 120)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nafath_calls');
    }
};
