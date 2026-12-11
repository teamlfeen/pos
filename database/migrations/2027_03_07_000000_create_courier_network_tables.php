<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 1: الشبكة وأنواع الشحن والأسعار.
// service_points: فرع (مرتبط بفرع المنشأة)، أو مركز فرز، أو نقطة استلام لدى شريك، أو خزانة ذكية. services = ما تقبله
// (الإيداع، والاستلام، والمرتجع، والدفع عند الاستلام)، وhours = ساعات العمل لكل يوم، وnational_address = الرمز المختصر للعنوان الوطني.
// locker_compartments: خانات الخزانة بمقاساتها وحالتها (والشحنة الحالية في المرحلة 5).
// shipment_types: الفئة (طرود، ومستندات، ومبرد…) وإعدادها في settings (الوزن والأبعاد وطرق التسليم والحرارة وشروط الحيوانات…).
// rate_cards: السعر حسب النطاق (المدينة نفسها، أو بين المدن، أو مسار محدد) والوزن والنوع، وعقد خاص لتاجر (party_id).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_points', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hub_id')->nullable()->constrained('service_points')->nullOnDelete();
            $table->string('type', 10);
            $table->string('code', 20);
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('operator', 120)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('district', 80)->nullable();
            $table->string('national_address', 8)->nullable();
            $table->string('address', 250)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('phone', 20)->nullable();
            $table->json('hours')->nullable();
            $table->json('services')->nullable();
            $table->decimal('max_weight', 8, 2)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['establishment_id', 'code']);
            $table->index(['establishment_id', 'type']);
        });

        Schema::create('locker_compartments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('size', 2);
            $table->string('status', 10)->default('free');
            $table->boolean('is_cold')->default(false);
            $table->timestamps();
            $table->unique(['service_point_id', 'code']);
        });

        Schema::create('shipment_types', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('category', 12);
            $table->string('code', 20);
            $table->string('name', 80);
            $table->string('name_en', 80)->nullable();
            $table->string('description', 300)->nullable();
            $table->decimal('surcharge', 10, 2)->default(0);
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['establishment_id', 'code']);
        });

        Schema::create('rate_cards', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignId('shipment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 6)->default('any');
            $table->string('from_city', 80)->nullable();
            $table->string('to_city', 80)->nullable();
            $table->decimal('base_weight', 8, 2)->default(0);
            $table->decimal('base_price', 10, 2)->default(0);
            $table->decimal('extra_kg_price', 10, 2)->default(0);
            $table->decimal('cod_fee', 10, 2)->default(0);
            $table->decimal('cod_percent', 5, 2)->default(0);
            $table->json('method_fees')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['establishment_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_cards');
        Schema::dropIfExists('shipment_types');
        Schema::dropIfExists('locker_compartments');
        Schema::dropIfExists('service_points');
    }
};
