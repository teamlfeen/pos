<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اشتراك واحد بكل المزايا، بلا تجربة مجانية، مع ضمان استرداد كامل خلال سنتين وحق الإلغاء في أي وقت:
 * - pay_by: مهلة الدفع الأول للمتجر المسجل حديثًا (الحالة pending).
 * - started_at: أول فترة مدفوعة، ومنها يُحسب الضمان.
 * - طلب الإلغاء (cancel_*) والاسترداد (refund_*، refunded_at) وتاريخ الإلغاء الفعلي.
 * والباقات القديمة تبقى لاشتراكاتها، لكنها لا تُعرض للبيع بعد اليوم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('pay_by')->nullable()->after('trial_ends_at');
            $table->timestamp('started_at')->nullable()->after('pay_by');
            $table->timestamp('cancel_requested_at')->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            $table->boolean('cancel_refund')->default(false);
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });

        // الضمان للمشتركين الحاليين يبدأ من أول دفعة مسجلة لهم
        DB::table('subscription_payments')->where('method', '!=', 'free')
            ->selectRaw('establishment_id, MIN(period_from) AS first_from')->groupBy('establishment_id')->get()
            ->each(fn ($r) => DB::table('subscriptions')->where('establishment_id', $r->establishment_id)->whereNull('started_at')
                ->update(['started_at' => $r->first_from]));

        if (DB::table('plans')->where('code', Plan::SINGLE)->doesntExist()) {
            DB::table('plans')->where('code', '!=', Plan::SINGLE)->update(['is_active' => false, 'is_featured' => false]);
            // عمود السنتين يُضاف في مايقريشن لاحق (2026_11_29_010000) ويأخذ قيمته هناك
            $row = array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, \Illuminate\Support\Arr::except(Plan::singleRow(), 'price_biennial'));
            DB::table('plans')->insert($row + ['created_at' => now(), 'updated_at' => now()]);
        } else {
            // قاعدة جديدة: مايقريشن المنصة أنشأ الاشتراك الواحد قبل وجود الأعمدة الإنجليزية
            $row = Plan::singleRow();
            DB::table('plans')->where('code', Plan::SINGLE)->whereNull('name_en')->update([
                'name_en' => $row['name_en'], 'tagline_en' => $row['tagline_en'], 'features_en' => json_encode($row['features_en']),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['pay_by', 'started_at', 'cancel_requested_at', 'cancel_reason', 'cancel_refund', 'refund_amount', 'refund_reference', 'refunded_at', 'cancelled_at']);
        });
    }
};
