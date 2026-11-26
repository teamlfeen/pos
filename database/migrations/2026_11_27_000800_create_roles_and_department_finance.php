<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أدوار مخصصة لكل منشأة، والصلاحيات قائمة مفاتيح
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('permissions');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
            $table->unique(['establishment_id', 'name']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('role')->constrained()->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
        });

        // دخل ومصروفات كل قسم
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
        });

        // التصنيع: مكونات الصنف المصنّع
        Schema::create('product_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('products');
            $table->decimal('quantity', 14, 4);
            $table->unique(['product_id', 'component_id']);
        });

        // أوامر المخزون: تعبئة يدوية / إنتاج / إتلاف
        Schema::create('stock_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained();
            $table->string('number', 30);
            $table->string('type', 20); // fill | production | waste
            $table->json('items'); // [{product_id, quantity, unit_cost?}]
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_orders');
        Schema::dropIfExists('product_components');
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
        Schema::table('cash_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('last_login_at');
        });
        Schema::dropIfExists('roles');
    }
};
