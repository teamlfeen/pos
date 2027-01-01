<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // نوع الفرع (TAS-2866): store = محل له موقع فعلي، وcloud = سحابي بلا محل (بيع إلكتروني أو منتجات رقمية)
        Schema::table('branches', function (Blueprint $table) {
            $table->string('site_type', 10)->default('store');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('site_type');
        });
    }
};
