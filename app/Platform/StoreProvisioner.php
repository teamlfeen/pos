<?php

namespace App\Platform;

use App\Accounting\Chart;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * إنشاء متجر جديد جاهز للبيع: المنشأة، والمالك، وفرع رئيسي بمعرض ومستودع وقسم،
 * وصندوق بحساب نقدية، والضرائب والأدوار ودليل الحسابات الافتراضية، واشتراك بانتظار الدفع الأول
 * (أو مهلة يحددها مشرف المنصة بـ trialDays).
 */
class StoreProvisioner
{
    /**
     * @param  array{store_name:string, owner_name:string, email:string, phone?:?string, password:string, brand_name?:?string}  $data
     */
    public function create(array $data, Plan $plan, string $cycle = 'monthly', ?int $trialDays = null): User
    {
        return DB::transaction(function () use ($data, $plan, $cycle, $trialDays) {
            $est = Establishment::create([
                'name' => $data['store_name'],
                'brand_name' => filled($data['brand_name'] ?? null) ? trim($data['brand_name']) : null,
                // المنشأة الجديدة تبدأ بالأساس وتضيف ما تحتاجه من قسم الإضافات
                'addons' => \App\Support\Addons::STARTER,
            ]);

            TaxRate::seedDefaults($est->id);
            Role::seedDefaults($est->id);

            $owner = User::create([
                'establishment_id' => $est->id,
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'role' => 'owner',
                'password' => $data['password'],
            ]);

            $activity = Activity::create(['establishment_id' => $est->id, 'name' => 'التجزئة', 'mode' => 'retail']);
            $branch = Branch::create([
                'establishment_id' => $est->id, 'activity_id' => $activity->id,
                'code' => 'MAIN', 'name' => 'الفرع الرئيسي', 'phone' => $data['phone'] ?? null,
            ]);
            $branch->users()->attach($owner->id, ['role' => 'owner']);

            $showroom = $branch->locations()->create(['type' => 'showroom', 'code' => 'SR1', 'name' => 'المعرض']);
            $branch->locations()->create(['type' => 'warehouse', 'code' => 'WH1', 'name' => 'المستودع', 'is_sellable' => false]);
            $department = $branch->departments()->create(['code' => 'D1', 'name' => 'عام', 'location_id' => $showroom->id]);

            $cash = FinancialAccount::create([
                'establishment_id' => $est->id, 'branch_id' => $branch->id, 'type' => 'cash', 'name' => 'نقدية الفرع الرئيسي',
            ]);
            CashRegister::create([
                'branch_id' => $branch->id, 'location_id' => $showroom->id, 'cash_account_id' => $cash->id,
                'department_id' => $department->id, 'code' => 'POS1', 'name' => 'صندوق 1',
            ]);

            Chart::ensure($est->id);

            // لا تجربة مجانية: المتجر يُجهَّز فورًا، والدخول مستمر حتى مهلة الدفع الأول، والطلب يصل إلى المشرف ليؤكد التحويل
            Subscription::create(['establishment_id' => $est->id, 'plan_id' => $plan->id, 'cycle' => $cycle] + ($trialDays
                ? ['status' => 'trial', 'trial_ends_at' => now()->addDays($trialDays)]
                : ['status' => 'pending', 'pay_by' => now()->addDays((int) config('platform.payment_days')),
                    'requested_plan_id' => $plan->id, 'requested_cycle' => $cycle, 'requested_at' => now()]));

            return $owner;
        });
    }
}
