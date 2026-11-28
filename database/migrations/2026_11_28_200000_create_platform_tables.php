<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المنصة: باقات الاشتراك، واشتراك كل منشأة، ومدفوعاتها، ومشرفو المنصة (حسابات منفصلة عن مستخدمي المتاجر)
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_yearly', 10, 2)->default(0);
            $table->unsignedInteger('max_branches')->nullable(); // null = بلا حد
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_registers')->nullable();
            $table->json('features')->nullable(); // نصوص العرض في صفحة الأسعار
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('trial'); // trial | active | suspended | cancelled
            $table->string('cycle', 10)->default('monthly'); // monthly | yearly
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable(); // نهاية الفترة المدفوعة، null = بلا نهاية
            $table->string('suspend_reason', 500)->nullable();
            $table->foreignId('requested_plan_id')->nullable()->constrained('plans')->nullOnDelete(); // طلب ترقية من المالك
            $table->string('requested_cycle', 10)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('cycle', 10);
            $table->unsignedInteger('periods')->default(1);
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('transfer'); // transfer | cash | card | free
            $table->string('reference', 100)->nullable();
            $table->timestamp('period_from');
            $table->timestamp('period_to');
            $table->unsignedBigInteger('recorded_by')->nullable(); // platform_admins.id
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        // المنشآت الموجودة قبل المنصة: أعلى باقة، فعالة بلا نهاية (لا يتغير عليها شيء)
        Plan::seedDefaults();
        $top = Plan::query()->orderByDesc('sort')->value('id');
        $now = now();
        DB::table('establishments')->whereNull('deleted_at')->orderBy('id')->pluck('id')->each(fn ($id) => DB::table('subscriptions')->insert([
            'establishment_id' => $id, 'plan_id' => $top, 'status' => 'active', 'cycle' => 'yearly',
            'created_at' => $now, 'updated_at' => $now,
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
