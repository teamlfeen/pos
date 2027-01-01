<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * خصم خاص لكل مسوّق (TAS-3201، طلب حسن 07/12): من يستخدم رمزه يأخذ خصمه هو بدل نسبة المنصة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketers', function (Blueprint $table) {
            $table->string('discount_type', 5)->nullable()->after('commission'); // null = نسب المنصة
            $table->decimal('discount', 10, 4)->nullable()->after('discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('marketers', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount']);
        });
    }
};
