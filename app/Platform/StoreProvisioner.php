<?php

namespace App\Platform;

use App\Accounting\Chart;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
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
     * المطعم أو المقهى (business_mode = restaurant) يبدأ جاهزًا لوضع المطعم: نشاط «مطاعم» للفرع، والصالة والمخزن،
     * و10 طاولات، وتصنيفات القائمة، ودور «المطبخ»، وإضافة المطعم مفعّلة.
     *
     * @param  array{store_name:string, store_name_other?:?string, owner_name:string, email:string, phone?:?string, password?:?string, brand_name?:?string, business_mode?:?string, business_kind?:?string}  $data
     */
    /**
     * اسم المنشأة بلغتيه من حقلي التسجيل (TAS-2748): المكتوب بحروف عربية هو name، والمكتوب بغيرها name_en.
     * وبلا اسم عربي يُنسخ الاسم اللاتيني إلى name (حقل إجباري في المستندات).
     *
     * @return array{0:string, 1:?string}
     */
    public static function names(string $primary, ?string $other = null): array
    {
        $all = array_values(array_filter([trim($primary), trim((string) $other)], fn ($n) => $n !== ''));
        $ar = current(array_filter($all, fn ($n) => Establishment::isArabic($n))) ?: null;
        $latin = current(array_filter($all, fn ($n) => ! Establishment::isArabic($n))) ?: null;

        return [$ar ?? $latin ?? trim($primary), $latin];
    }

    public function create(array $data, Plan $plan, string $cycle = 'monthly', ?int $trialDays = null): User
    {
        $food = ($data['business_mode'] ?? 'retail') === 'restaurant';
        $mode = $food ? 'restaurant' : 'retail';
        // النشاط الفعلي من أنواع فئته، وإلا النوع الافتراضي للفئة
        $kind = isset(Activity::kinds($mode)[$data['business_kind'] ?? '']) ? $data['business_kind'] : Activity::defaultKind($mode);

        return DB::transaction(function () use ($data, $plan, $cycle, $trialDays, $food, $mode, $kind) {
            [$name, $nameEn] = self::names($data['store_name'], $data['store_name_other'] ?? null);
            $est = Establishment::create([
                'name' => $name,
                'name_en' => $nameEn,
                'brand_name' => filled($data['brand_name'] ?? null) ? trim($data['brand_name']) : null,
                'business_mode' => $mode,
                'business_kind' => $kind,
                // المنشأة الجديدة تبدأ بالأساس وتضيف ما تحتاجه من قسم الإضافات
                'addons' => $food ? \App\Support\Addons::STARTER_RESTAURANT
                    : (\App\Support\ActivityCatalog::sectorOf($kind) === 'rental' ? array_values(array_unique([...\App\Support\Addons::STARTER, ...\App\Support\Addons::STARTER_RENTAL]))
                        : (in_array($kind, \App\Support\Tailoring::KINDS, true) ? array_values(array_unique([...\App\Support\Addons::STARTER, ...\App\Support\Addons::STARTER_TAILORING]))
                            : (in_array($kind, \App\Support\Vehicles::KINDS, true) ? \App\Support\Addons::STARTER_VEHICLES : \App\Support\Addons::STARTER))),
            ]);

            TaxRate::seedDefaults($est->id);
            Role::seedDefaults($est->id, $food);

            $ownerData = [
                'establishment_id' => $est->id,
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'role' => 'owner',
            ];
            // بلا كلمة مرور (إنشاء المشرف من /admin): المالك يعيّنها من رابط الدعوة
            $owner = filled($data['password'] ?? null)
                ? User::create($ownerData + ['password' => $data['password']])
                : \App\Services\UserInvitation::create($ownerData);

            $activity = Activity::create(['establishment_id' => $est->id, 'mode' => $mode, 'kind' => $kind, 'name' => Activity::kindLabel($kind)]);
            $branch = Branch::create([
                'establishment_id' => $est->id, 'activity_id' => $activity->id,
                'code' => 'MAIN', 'name' => 'الفرع الرئيسي', 'phone' => $data['phone'] ?? null,
            ]);
            $branch->users()->attach($owner->id, ['role' => 'owner']);

            $showroom = $branch->locations()->create(['type' => 'showroom', 'code' => 'SR1', 'name' => $food ? 'الصالة' : 'المعرض']);
            $branch->locations()->create(['type' => 'warehouse', 'code' => 'WH1', 'name' => $food ? 'المخزن' : 'المستودع', 'is_sellable' => false]);
            $department = $branch->departments()->create(['code' => 'D1', 'name' => $food ? 'المطعم' : 'عام', 'location_id' => $showroom->id]);
            if ($food) {
                self::restaurant($est, $branch);
            }
            // محل الخياطة: مشغل تُفتح عليه أوامر التفصيل
            if (in_array($kind, \App\Support\Tailoring::KINDS, true)) {
                $branch->locations()->create(['type' => 'service_center', 'service_kind' => 'tailoring', 'code' => 'TL1', 'name' => 'المشغل', 'is_sellable' => false]);
            }
            // تصنيفات البداية حسب النشاط (قالبه)، يعدّلها المالك لاحقًا
            foreach (Activity::starterCategories($kind) ?: ($food ? self::MENU_CATEGORIES : []) as $i => $name) {
                Category::create(['establishment_id' => $est->id, 'name' => $name, 'sort' => $i + 1]);
            }

            $cash = FinancialAccount::create([
                'establishment_id' => $est->id, 'branch_id' => $branch->id, 'type' => 'cash', 'name' => 'نقدية الفرع الرئيسي',
            ]);
            CashRegister::create([
                'branch_id' => $branch->id, 'location_id' => $showroom->id, 'cash_account_id' => $cash->id,
                'department_id' => $department->id, 'code' => 'POS1', 'name' => 'صندوق 1',
                // المطعم يبيع باللمس من شبكة الأصناف بالتصنيفات
                'pos_mode' => $food ? 'touch' : 'keys',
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

    /** تجهيز المطعم: الطاولات (والتصنيفات من قالب النشاط) */
    private static function restaurant(Establishment $est, Branch $branch): void
    {
        foreach (range(1, 10) as $n) {
            DiningTable::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'name' => 'طاولة '.$n, 'area' => 'الصالة', 'seats' => 4, 'sort' => $n]);
        }
    }

    public const MENU_CATEGORIES = ['الأطباق الرئيسية', 'المقبلات والسلطات', 'المشروبات الساخنة', 'المشروبات الباردة', 'الحلويات'];
}
