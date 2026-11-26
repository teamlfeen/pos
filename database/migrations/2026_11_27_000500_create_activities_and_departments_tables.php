<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أنشطة المنشأة (تجزئة، مطعم، ...)، والفرع يتبع نشاطاً واحداً
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('mode', 20)->default('retail'); // retail | restaurant
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->after('establishment_id')->constrained()->nullOnDelete();
        });

        // أقسام داخل الفرع (إلكترونيات، ملابس، ...) — كل قسم يبيع من موقع محدد
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::table('cash_registers', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->after('establishment_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('activity_id'));
        Schema::table('cash_registers', fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
        Schema::dropIfExists('departments');
        Schema::table('branches', fn (Blueprint $table) => $table->dropConstrainedForeignId('activity_id'));
        Schema::dropIfExists('activities');
    }
};
