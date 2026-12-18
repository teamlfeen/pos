<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نشاط النادي الرياضي (TAS-3615): باقات اشتراك بفئات ومدد وحدود زيارات وتجميد وفروع، تُباع صنفَ خدمة،
 * وعضوية لكل مشترك برقم ورابط تُمدَّد وتُجمَّد وتُلغى بسجل لكل عملية، والدخول الإلكتروني بالرمز عند الاستقبال.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_plans', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // صنف البيع (خدمة)
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('category', 60)->nullable(); // الفئة: رجال، نساء، ذهبي… والتمديد داخل الفئة نفسها
            $t->string('category_en', 60)->nullable();
            $t->string('gender', 6)->default('any'); // any | male | female
            $t->unsignedSmallInteger('period')->default(1);
            $t->string('period_unit', 5)->default('month'); // day | week | month | year
            $t->decimal('price', 14, 2)->default(0);
            $t->unsignedInteger('visits')->nullable(); // حد الزيارات في المدة (null = بلا حد)
            $t->unsignedSmallInteger('freeze_days')->default(0); // أيام التجميد المسموحة في الاشتراك
            $t->unsignedTinyInteger('freeze_times')->default(0); // عدد مرات التجميد
            $t->unsignedSmallInteger('pt_sessions')->default(0); // جلسات المدرب المشمولة
            $t->json('branch_ids')->nullable(); // الفروع المسموحة (null = كل الفروع)
            $t->boolean('online')->default(true); // يُباع في بوابة المشتركين
            $t->text('description')->nullable();
            $t->text('description_en')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('gym_memberships', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('gym_plan_id')->constrained()->restrictOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // فرع التسجيل
            $t->string('number', 12)->unique(); // رقم العضوية في بطاقة المحفظة
            $t->string('token', 43)->unique(); // رابط العضوية وأساس رمز الدخول المتجدد
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status', 10)->default('active'); // active | cancelled (المجمّدة والمنتهية محسوبة)
            $t->date('frozen_from')->nullable();
            $t->date('frozen_until')->nullable();
            // الرصيد نسخة من الباقات وقت البيع، ويزيد مع كل تمديد (تعديل الباقة لاحقًا لا يغيّر العضويات القائمة)
            $t->unsignedInteger('visits_total')->nullable(); // null = بلا حد
            $t->unsignedInteger('visits_used')->default(0);
            $t->unsignedSmallInteger('freeze_days_total')->default(0);
            $t->unsignedSmallInteger('freeze_days_used')->default(0);
            $t->unsignedTinyInteger('freeze_times_total')->default(0);
            $t->unsignedTinyInteger('freezes_used')->default(0);
            $t->unsignedSmallInteger('pt_sessions_left')->default(0);
            $t->string('source', 10)->default('manual'); // pos | online | manual
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamp('last_checkin_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'status', 'ends_on']);
            $t->index(['party_id', 'status']);
        });
        // سجل العضوية: من ومتى وماذا، والنهاية قبل العملية وبعدها
        Schema::create('gym_membership_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('gym_membership_id')->constrained()->cascadeOnDelete();
            $t->string('action', 12); // created | extended | compensated | frozen | unfrozen | cancelled | reactivated | returned
            $t->integer('days')->nullable();
            $t->date('ends_before')->nullable();
            $t->date('ends_after')->nullable();
            $t->foreignId('gym_plan_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 200)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('by', 10)->default('staff'); // staff | member | system
            $t->timestamp('reversed_at')->nullable(); // أُلغي أثره بمرتجع الفاتورة
            $t->timestamp('created_at')->nullable();
            $t->index(['gym_membership_id', 'id']);
        });
        Schema::create('gym_checkins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('gym_membership_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('allowed');
            $t->string('reason', 20)->nullable(); // سبب الرفض: expired | frozen | cancelled | upcoming | visits | branch | code | unknown
            $t->boolean('counted')->default(false); // حُسبت زيارة (أول دخول في اليوم)
            $t->string('method', 8)->default('scan'); // scan | number | manual
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['establishment_id', 'created_at']);
            $t->index(['gym_membership_id', 'created_at']);
        });
        // المدربون والحصص على حجز المواعيد: الخدمة مشمولة للمشتركين أو تُخصم من جلسات المدرب، والموعد يحفظ العضوية التي غطّته
        Schema::table('bookable_services', function (Blueprint $t) {
            $t->string('gym_cover', 8)->nullable()->after('prepay'); // null | members | pt
        });
        Schema::table('appointments', function (Blueprint $t) {
            $t->foreignId('gym_membership_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
        });
        // بطاقة العضوية في Apple Wallet وGoogle Wallet: رقمها يمسحه الاستقبال
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->foreignId('gym_membership_id')->nullable()->unique()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('gym_membership_id');
        });
        Schema::table('appointments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('gym_membership_id');
        });
        Schema::table('bookable_services', function (Blueprint $t) {
            $t->dropColumn('gym_cover');
        });
        Schema::dropIfExists('gym_checkins');
        Schema::dropIfExists('gym_membership_logs');
        Schema::dropIfExists('gym_memberships');
        Schema::dropIfExists('gym_plans');
    }
};
