<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مدة التجهيز يضبطها التاجر صراحة عند تفعيل الاستلام (TAS-3771): بلا قيمة افتراضية، ولا تُعرض للعميل قبل ضبطها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->unsignedSmallInteger('prep_minutes')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->unsignedSmallInteger('prep_minutes')->nullable(false)->default(30)->change();
        });
    }
};
