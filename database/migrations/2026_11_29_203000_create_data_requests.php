<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // طلبات أصحاب البيانات (حذف، نسخة، تصحيح) من صفحة «طلب حذف البيانات» العامة، يعالجها مشرفو المنصة
        Schema::create('data_requests', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('name', 120);
            $t->string('email', 150);
            $t->string('phone', 20)->nullable();
            $t->string('store_name', 150)->nullable();
            $t->text('message')->nullable();
            $t->string('status', 20)->default('new');
            $t->text('note')->nullable();
            $t->timestamp('handled_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
    }
};
