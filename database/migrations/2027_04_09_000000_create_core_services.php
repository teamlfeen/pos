<?php

use App\Platform\ServicePricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// التسعير حسب الخدمة (TAS-3498): الخدمات الأساسية وأسعارها، وخدمات اشتراك المنشأة (null = اشتراك قديم بسعر الباقة)،
// وبنود الفاتورة القادمة لما يُضاف أثناء الفترة المدفوعة بنسبة المدة المتبقية
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_services', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name', 60);
            $table->string('name_en', 60)->nullable();
            $table->string('description', 300)->nullable();
            $table->string('description_en', 300)->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            // سعر الفرع الإضافي (null = الخدمة لا تُسعّر بالفروع)، وخصم الفروع عليه
            $table->decimal('branch_monthly', 10, 2)->nullable();
            $table->decimal('branch_yearly', 10, 2)->nullable();
            $table->boolean('branch_discount')->default(false);
            // ما تشمله: لكل فرع إن كانت تُسعّر بالفروع، وإلا للمنشأة
            $table->unsignedSmallInteger('registers_included')->default(0);
            $table->unsignedSmallInteger('users_included')->default(0);
            $table->unsignedInteger('products_included')->nullable();
            $table->json('addons')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->json('services')->nullable()->after('cycle');
        });

        Schema::create('subscription_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->json('added');
            $table->json('state');
            $table->decimal('before_total', 10, 2);
            $table->decimal('after_total', 10, 2);
            $table->decimal('fraction', 8, 6);
            $table->decimal('amount', 10, 2);
            $table->timestamp('period_to')->nullable();
            $table->foreignId('subscription_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['subscription_id', 'subscription_payment_id'], 'sub_charges_sub_payment_idx');
        });

        $now = now();
        foreach (ServicePricing::DEFAULT_SERVICES as $i => $row) {
            DB::table('core_services')->insert(['addons' => json_encode($row['addons']), 'sort' => $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now] + array_diff_key($row, ['addons' => 1]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_charges');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('services');
        });
        Schema::dropIfExists('core_services');
    }
};
