<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TAS-2928: ملفات وروابط يسلّمها التاجر أو المساعد الذكي لطلب إلكتروني (تصميم، تقرير، رابط جلسة…)، ويحمّلها العميل من صفحة طلبه */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_deliverables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 10); // file | link
            $t->string('name', 190);
            $t->string('path')->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->string('url', 500)->nullable();
            $t->string('note', 500)->nullable();
            $t->string('token', 40)->unique();
            $t->unsignedSmallInteger('downloads')->default(0);
            $t->foreignId('mcp_grant_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_deliverables');
    }
};
