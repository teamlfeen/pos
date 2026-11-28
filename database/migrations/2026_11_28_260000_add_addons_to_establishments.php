<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** الإضافات المفعّلة للمنشأة (مفاتيح App\Support\Addons). null = كل الإضافات (المنشآت القائمة قبل هذا القسم) */
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->json('addons')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropColumn('addons');
        });
    }
};
