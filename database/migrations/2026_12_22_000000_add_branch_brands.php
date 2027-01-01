<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هوية خاصة لكل فرع (TAS-2971): ميزة تمنحها المنصة لمنشأة مختارة (establishments.branch_brands: on والسجل)،
 * ثم لكل فرع اسم علامة وشعاران ولون (branches.brand)، أو يتبع هوية المنشأة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->json('branch_brands')->nullable();
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->json('brand')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('brand'));
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn('branch_brands'));
    }
};
