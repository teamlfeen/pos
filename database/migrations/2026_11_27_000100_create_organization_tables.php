<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('vat_number', 15)->nullable();
            $table->string('cr_number', 20)->nullable();
            $table->string('business_mode', 20)->default('retail'); // retail | restaurant
            $table->char('currency', 3)->default('SAR');
            $table->decimal('vat_rate', 5, 2)->default(15);
            $table->boolean('prices_include_vat')->default(true);
            $table->string('logo_path')->nullable();
            $table->json('address')->nullable(); // العنوان الوطني
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->json('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['establishment_id', 'code']);
        });

        // معرض أو مستودع
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // showroom | warehouse
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('is_sellable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['branch_id', 'code']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('establishment_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('role', 30)->default('employee')->after('phone'); // owner | manager | cashier | employee | storekeeper
            $table->boolean('is_active')->default(true);
        });

        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30)->nullable(); // يغطي دور المستخدم داخل هذا الفرع
            $table->primary(['branch_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('establishment_id');
            $table->dropColumn(['phone', 'role', 'is_active']);
        });
        Schema::dropIfExists('locations');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('establishments');
    }
};
