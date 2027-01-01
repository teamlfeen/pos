<?php

namespace App\Platform;

use App\Accounting\Chart;
use App\Courier\Network;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\DiningLayout;
use App\Services\GymMemberships;
use App\Services\Medical;
use App\Services\MessageCredits;
use App\Services\ProductLibrary;
use App\Services\UserInvitation;
use App\Support\ActivityCatalog;
use App\Support\AddonFit;
use App\Support\AddonPolicy;
use App\Support\Addons;
use App\Support\Gifting;
use App\Support\Tailoring;
use App\Support\Vehicles;
use Illuminate\Support\Facades\DB;

/**
 * إنشاء متجر جديد جاهز للبيع: المنشأة، والمالك، وفرع رئيسي بمعرض ومستودع وقسم،
 * وصندوق بحساب نقدية، والضرائب والأدوار ودليل الحسابات الافتراضية، واشتراك بتجربة مجانية trialDays
 * (التسجيل الذاتي، أو مهلة يحددها مشرف المنصة)، وبلاها اشتراك بانتظار الدفع الأول.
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
        $mode = in_array($data['business_mode'] ?? null, ['restaurant', 'courier'], true) ? $data['business_mode'] : 'retail';
        $food = $mode === 'restaurant';
        $courier = $mode === 'courier'; // شركة شحن وتوصيل (TAS-3370)
        // النشاط الفعلي من أنواع فئته، وإلا النوع الافتراضي للفئة
        $kind = isset(Activity::kinds($mode)[$data['business_kind'] ?? '']) ? $data['business_kind'] : Activity::defaultKind($mode);

        return DB::transaction(function () use ($data, $plan, $cycle, $trialDays, $food, $courier, $mode, $kind) {
            [$name, $nameEn] = self::names($data['store_name'], $data['store_name_other'] ?? null);
            $est = Establishment::create([
                'name' => $name,
                'name_en' => $nameEn,
                'brand_name' => filled($data['brand_name'] ?? null) ? trim($data['brand_name']) : null,
                'business_mode' => $mode,
                'business_kind' => $kind,
                // المنشأة الجديدة تبدأ بالأساس وتضيف ما تحتاجه من قسم الإضافات
                // إضافات البداية حسب النشاط، ومعها ما تحدده خريطة الإضافات لنشاطه (TAS-2951)
                // المنشأة الجديدة لا تبدأ بإضافة أوقفتها المنصة أو قصرتها على المنشآت الحالية (TAS-3074)
                'addons' => array_values(array_filter(array_unique([...($food ? Addons::STARTER_RESTAURANT : ($courier ? Addons::STARTER_COURIER
                    : (ActivityCatalog::sectorOf($kind) === 'rental' ? array_values(array_unique([...Addons::STARTER, ...Addons::STARTER_RENTAL]))
                        : (in_array($kind, Tailoring::KINDS, true) ? array_values(array_unique([...Addons::STARTER, ...Addons::STARTER_TAILORING]))
                            : (in_array($kind, Vehicles::KINDS, true) ? Addons::STARTER_VEHICLES
                                : (in_array($kind, Gifting::KINDS, true) ? Addons::STARTER_GIFTS : Addons::STARTER)))))), ...AddonFit::starters($kind)]), fn ($k) => AddonPolicy::of($k)['state'] === 'all')),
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
                : UserInvitation::create($ownerData);

            $activity = Activity::create(['establishment_id' => $est->id, 'mode' => $mode, 'kind' => $kind, 'name' => Activity::kindLabel($kind)]);
            ActivityAccess::provision($est, $kind); // فئات النشاط المسموحة قبل التوثيق (TAS-2972)
            $branch = Branch::create([
                'establishment_id' => $est->id, 'activity_id' => $activity->id,
                'code' => 'MAIN', 'name' => 'الفرع الرئيسي', // بلا هاتف: جوال المالك للتواصل معه لا هاتف الفرع (طلب حسن #15)
            ]);
            $branch->users()->attach($owner->id, ['role' => 'owner']);

            // النادي الرياضي يبيع اشتراكاته من الاستقبال لا من «المعرض» (TAS-3618)
            $gym = in_array($kind, DemoAccounts::GYM_KINDS, true);
            $showroom = $branch->locations()->create(['type' => 'showroom', 'code' => 'SR1', 'name' => $food ? 'الصالة' : ($courier || $gym ? 'مكتب الاستقبال' : 'المعرض')]);
            $branch->locations()->create(['type' => 'warehouse', 'code' => 'WH1', 'name' => $food ? 'المخزن' : ($courier ? 'مستودع الشحنات' : 'المستودع'), 'is_sellable' => false]);
            $department = $branch->departments()->create(['code' => 'D1', 'name' => $food ? 'المطعم' : ($courier ? 'العمليات' : 'عام'), 'location_id' => $showroom->id]);
            if ($food) {
                self::diningTables($est, $branch);
            }
            // شركة الشحن: الفرع نقطةً في الشبكة، ومركز الفرز، وأنواع الشحن، والأسعار، والأدوار
            if ($courier) {
                Network::starter($est, $branch);
            }
            // محل الخياطة: مشغل تُفتح عليه أوامر التفصيل
            if (in_array($kind, Tailoring::KINDS, true)) {
                $branch->locations()->create(['type' => 'service_center', 'service_kind' => 'tailoring', 'code' => 'TL1', 'name' => 'المشغل', 'is_sellable' => false]);
            }
            // الصيانة المنزلية (TAS-3953): مركز يخرج منه الفنيون، بأوقات زيارة جاهزة، والأجهزة والمناطق من صفحة إعداده
            if ($kind === 'home_maintenance') {
                $branch->locations()->create(['type' => 'service_center', 'service_kind' => 'home', 'code' => 'HS1', 'name' => 'الصيانة المنزلية', 'is_sellable' => false,
                    'settings' => ['booking' => ['on' => true, 'from' => '09:00', 'to' => '21:00', 'slot' => 120, 'capacity' => 2, 'days' => [0, 1, 2, 3, 4, 6]]]]);
            }
            // محل الهدايا والورد (TAS-2934): مجموعتا التغليف والإضافات جاهزتان لربطهما بالباقات
            if (in_array($kind, Gifting::KINDS, true)) {
                self::gifting($est);
            }
            // المجمع الطبي والمستشفى والعيادة (TAS-2979): العيادات حسب النشاط وخدمتا الكشف والمتابعة
            if (in_array($kind, Medical::KINDS, true)) {
                app(Medical::class)->starter($est, $branch, $kind);
            }
            // مكتبات المنتجات الجاهزة لنشاطه مفعّلة من البداية (TAS-3103)
            app(ProductLibrary::class)->enableSuggested($est);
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
            // النادي الرياضي: بوابة المشتركين جاهزة من البداية على fit.lfeen.com/{slug} (TAS-3617)
            GymMemberships::ensurePortal($est);

            // بتجربة: الدخول مجاني حتى نهايتها ثم يدفع المالك (TAS-3386). وبلاها: الدخول مستمر حتى مهلة الدفع الأول، والطلب يصل إلى المشرف
            Subscription::create(['establishment_id' => $est->id, 'plan_id' => $plan->id, 'cycle' => $cycle] + ($trialDays
                ? ['status' => 'trial', 'trial_ends_at' => now()->addDays($trialDays)]
                : ['status' => 'pending', 'pay_by' => now()->addDays((int) config('platform.payment_days')),
                    'requested_plan_id' => $plan->id, 'requested_cycle' => $cycle, 'requested_at' => now()]));

            // رصيد رسائل ترحيبي (TAS-2883): تعمل رسائل التذكير والتنبيه من اليوم الأول
            if (($welcome = MessageCredits::settings()['welcome']) > 0) {
                MessageCredits::move($est, 'grant', $welcome, __('رصيد ترحيبي'));
            }

            return $owner;
        });
    }

    /** تجهيز المطعم: الطابق الأرضي وقسم «الصالة» و10 طاولات، والفرع السحابي بلا صالة فلا طاولات (TAS-3616) */
    public static function diningTables(Establishment $est, Branch $branch): void
    {
        if ($branch->isCloud()) {
            return;
        }
        $section = DiningLayout::ensure($branch);
        foreach (range(1, 10) as $n) {
            DiningTable::create(DiningLayout::placeAttrs($section) + ['name' => 'طاولة '.$n, 'seats' => 4, 'min_seats' => 1, 'sort' => $n]);
        }
    }

    /** مجموعات الإضافات الجاهزة لمحل الهدايا والورد */
    private static function gifting(Establishment $est): void
    {
        foreach (Gifting::STARTER_MODIFIERS as $i => [$name, $nameEn, $min, $max, $options]) {
            $group = ModifierGroup::create(['establishment_id' => $est->id, 'name' => $name, 'name_en' => $nameEn, 'min_select' => $min, 'max_select' => $max, 'sort' => $i + 1]);
            foreach ($options as $j => [$opt, $optEn, $price, $default]) {
                $group->options()->create(['name' => $opt, 'name_en' => $optEn, 'price' => $price, 'is_default' => $default, 'sort' => $j + 1]);
            }
        }
    }

    public const MENU_CATEGORIES = ['الأطباق الرئيسية', 'المقبلات والسلطات', 'المشروبات الساخنة', 'المشروبات الباردة', 'الحلويات'];
}
