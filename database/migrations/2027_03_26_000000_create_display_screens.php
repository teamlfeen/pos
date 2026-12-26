<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شاشات العرض الإعلانية (TAS-3379): شاشة لكل مكان في الفرع برابط عام سري /tv/{token} يُفتح بملء الشاشة على أي تلفزيون أو متصفح،
// وقائمة شرائح مرتبة تتبدّل وحدها: بنر (صورة أو فيديو)، وعرض قائم بسعره قبل الخصم وبعده، وأصناف تصنيف بأسعارها الحالية، ونص ترويجي.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_screens', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('token', 32)->unique();
            $t->string('orientation', 10)->default('landscape'); // landscape | portrait
            $t->string('lang', 4)->default('ar'); // ar | en | both
            $t->string('theme', 6)->default('dark'); // dark | light
            $t->boolean('hide_out_of_stock')->default(true);
            $t->boolean('show_header')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_seen_at')->nullable();
            $t->string('user_agent', 200)->nullable();
            $t->timestamps();
        });

        Schema::create('display_slides', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('display_screen_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->string('type', 12); // media | promotion | category | text
            $t->unsignedSmallInteger('seconds')->default(8);
            $t->boolean('is_active')->default(true);
            $t->json('config')->nullable();
            $t->timestamps();
            $t->index(['display_screen_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_slides');
        Schema::dropIfExists('display_screens');
    }
};
