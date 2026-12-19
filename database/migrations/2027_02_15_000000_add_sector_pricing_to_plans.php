<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سعر الاشتراك حسب فئة النشاط (TAS-3164): سعر الباقة الموحد هو الأساس، ولكل فئة سعر خاص اختياري،
 * وكل نشاط بعد الأول له سعر تحدده المنصة. المشترك يبقى على شروطه (price_terms) حتى موعد التغيير المعلن له (price_change_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('sector_prices')->nullable(); // {sector: {monthly, yearly, biennial}}، والفارغ = سعر الباقة
            $table->decimal('extra_activity_monthly', 10, 2)->default(0);
            $table->decimal('extra_activity_yearly', 10, 2)->default(0);
            $table->decimal('extra_activity_biennial', 10, 2)->default(0);
        });
        Schema::create('plan_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->json('changes'); // [{label, from, to}]
            $table->date('applies_from')->nullable(); // أقرب موعد يُطبّق فيه على المشتركين الحاليين
            $table->unsignedInteger('notified')->default(0);
            $table->timestamps();
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->json('price_terms')->nullable(); // {base, extra_unit, sector} كما دُفع آخر مرة
            $table->timestamp('price_change_at')->nullable(); // قبل هذا الموعد يُجدَّد بالشروط المحفوظة
        });
        foreach (['subscription_payments', 'online_payments'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->json('breakdown')->nullable());
        }

        // المشتركون الحاليون: شروطهم = سعر باقتهم الآن
        $plans = DB::table('plans')->get()->keyBy('id');
        DB::table('subscriptions')->whereNotNull('plan_id')->orderBy('id')->each(function ($s) use ($plans) {
            $plan = $plans[$s->plan_id] ?? null;
            $price = $plan ? (float) ($plan->{'price_'.($s->cycle ?: 'monthly')} ?? 0) : 0;
            DB::table('subscriptions')->where('id', $s->id)->update(['price_terms' => json_encode(['base' => $price, 'extra_unit' => 0, 'sector' => null])]);
        });
    }

    public function down(): void
    {
        foreach (['subscription_payments', 'online_payments'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('breakdown'));
        }
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['price_terms', 'price_change_at']));
        Schema::dropIfExists('plan_price_changes');
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['sector_prices', 'extra_activity_monthly', 'extra_activity_yearly', 'extra_activity_biennial']));
    }
};
