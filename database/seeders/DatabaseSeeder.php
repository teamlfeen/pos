<?php

namespace Database\Seeders;

use App\Accounting\Budgets;
use App\Accounting\Ledger;
use App\Delivery\DeliveryApps;
use App\Models\Activity;
use App\Models\AddonEvent;
use App\Models\AddonPrice;
use App\Models\AddonSubscription;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\ChequeBook;
use App\Models\CustomerGroup;
use App\Models\CustomField;
use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use App\Models\Department;
use App\Models\DiningFloor;
use App\Models\DiningSection;
use App\Models\DiningTable;
use App\Models\DiscountCategory;
use App\Models\DiscountPartner;
use App\Models\DiscountPlan;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Influencer;
use App\Models\Invoice;
use App\Models\KitchenStation;
use App\Models\Location;
use App\Models\LoyaltyTransaction;
use App\Models\ModifierGroup;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PosApproval;
use App\Models\PosVoid;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Purchase;
use App\Models\RegisterSession;
use App\Models\RentalItem;
use App\Models\Role;
use App\Models\SalesTarget;
use App\Models\StockBatch;
use App\Models\StoreBanner;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\WarrantyAgent;
use App\Platform\StoreProvisioner;
use App\Services\AccountTransferService;
use App\Services\AdvanceService;
use App\Services\ChequeService;
use App\Services\CustomerCollection;
use App\Services\DigitalGoods;
use App\Services\DiningLayout;
use App\Services\DiscountCards;
use App\Services\DisplayScreens;
use App\Services\EndOfServiceService;
use App\Services\FixedAssetService;
use App\Services\GiftCardService;
use App\Services\HrService;
use App\Services\InvoiceRequestService;
use App\Services\Loyalty;
use App\Services\MenuOrdering;
use App\Services\OnlineOrderService;
use App\Services\PartyAddressService;
use App\Services\PartyVoucherService;
use App\Services\PosApprovalService;
use App\Services\PrepaymentService;
use App\Services\ProductLibrary;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use App\Services\PurchaseService;
use App\Services\QuotationService;
use App\Services\RegisterSessionService;
use App\Services\RentalCatalog;
use App\Services\Rentals;
use App\Services\RestaurantOrders;
use App\Services\SaleService;
use App\Services\StockCountService;
use App\Services\StockOrderService;
use App\Services\StockService;
use App\Services\StockTransferService;
use App\Services\StoreCarts;
use App\Services\TransferRequestService;
use App\Services\VariantService;
use App\Services\WorkOrderService;
use App\Support\Addons;
use App\Support\HijriSeasons;
use App\Support\OptionPresets;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** بيانات تجريبية لعرض النظام */
class DatabaseSeeder extends Seeder
{
    /** في الاختبارات تُبنى بيانات مختصرة؛ true = بيانات التجربة كاملة (اختبار فحص النماذج) */
    public static bool $full = false;

    public function run(): void
    {
        $est = Establishment::create([
            'name' => 'مؤسسة لفين التجارية',
            'name_en' => 'Lfeen Trading Est.',
            'business_kind' => 'supermarket',
            'vat_number' => '300000000000003',
            'cr_number' => '1010000000',
            'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد', 'building_number' => '2322',
                'additional_number' => '8228', 'postal_code' => '12214', 'short_address' => 'RRRD2929', 'business_category_en' => 'Retail'],
            // ولاء: نقطة لكل ريال، النقطة بـ 5 هللات (5% استرداد)، تنتهي بعد سنة
            'settings' => ['loyalty' => ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.05, 'min_redeem' => 100, 'max_redeem_pct' => 50, 'expiry_months' => 12, 'birthday_points' => 50],
                'scale' => ['enabled' => true, 'prefix' => '2', 'plu_digits' => 5, 'mode' => 'weight']],
        ]);

        TaxRate::seedDefaults($est->id);
        $roles = Role::seedDefaults($est->id);

        $owner = User::create([
            'establishment_id' => $est->id,
            'name' => 'مدير النظام',
            'email' => 'admin@lfeen.test',
            'phone' => '0500000000',
            'role' => 'owner',
            'password' => 'Admin@123',
        ]);
        $cashier = User::create([
            'establishment_id' => $est->id,
            'name' => 'كاشير الفرع الرئيسي',
            'email' => 'cashier@lfeen.test',
            'role' => 'cashier',
            'role_id' => $roles['كاشير']->id,
            'password' => 'Cashier@123',
        ]);

        // مشرف الفرع: يوافق برمزه على خصم الكاشير فوق 10%
        $manager = User::create([
            'establishment_id' => $est->id,
            'name' => 'مشرف الفرع',
            'email' => 'manager@lfeen.test',
            'role' => 'manager',
            'role_id' => $roles['مدير فرع']->id,
            'password' => 'Manager@123',
            'pos_pin' => '1234',
        ]);

        $employee = User::create([
            'establishment_id' => $est->id,
            'name' => 'موظف الصالة',
            'email' => 'employee@lfeen.test',
            'role' => 'employee',
            'role_id' => $roles['موظف صالة']->id,
            'password' => 'Employee@123',
        ]);
        $storekeeper = User::create([
            'establishment_id' => $est->id,
            'name' => 'أمين المستودع',
            'email' => 'store@lfeen.test',
            'role' => 'storekeeper',
            'role_id' => $roles['أمين مستودع']->id,
            'password' => 'Store@123',
        ]);
        $driver = User::create([
            'establishment_id' => $est->id,
            'name' => 'ماجد المندوب',
            'email' => 'driver@lfeen.test',
            'phone' => '0550001111',
            'custody_limit' => 1500,
            'role' => 'employee',
            'role_id' => $roles['مندوب توصيل']->id,
            'password' => 'Driver@123',
        ]);

        $retail = Activity::create(['establishment_id' => $est->id, 'name' => 'سوبر ماركت', 'mode' => 'retail', 'kind' => 'supermarket']);
        Activity::create(['establishment_id' => $est->id, 'name' => 'مقهى', 'mode' => 'restaurant', 'kind' => 'cafe', 'is_active' => false]);

        $bank = FinancialAccount::create([
            'establishment_id' => $est->id, 'type' => 'bank', 'name' => 'مصرف الراجحي - الحساب الجاري',
            'bank_name' => 'مصرف الراجحي', 'iban' => 'SA0380000000608010167519', 'balance' => 150000, // رصيد افتتاحي
        ]);
        $bank2 = FinancialAccount::create([
            'establishment_id' => $est->id, 'type' => 'bank', 'name' => 'البنك الأهلي - المبيعات',
            'bank_name' => 'البنك الأهلي السعودي', 'iban' => 'SA4410000001234567891234', 'balance' => 10000,
        ]);
        // مزودا «اشترِ الآن وادفع لاحقًا»: يظهر كل منهما زرًّا في نافذة الدفع
        foreach (FinancialAccount::BNPL_PROVIDERS as $provider) {
            FinancialAccount::create(['establishment_id' => $est->id, 'type' => 'bnpl', 'name' => $provider]);
        }

        $branches = [
            ['MAIN', 'الفرع الرئيسي - العليا', ['إلكترونيات', 'أدوات منزلية']],
            ['JED', 'فرع جدة - التحلية', ['ملابس']],
        ];

        foreach ($branches as $i => [$code, $name, $departments]) {
            $branch = Branch::create([
                'establishment_id' => $est->id, 'activity_id' => $retail->id,
                'code' => $code, 'name' => $name, 'phone' => '011000000'.$i,
            ]);
            $branch->users()->attach([
                $owner->id => ['role' => 'owner'], $cashier->id => ['role' => 'cashier'], $manager->id => ['role' => 'manager'],
                $employee->id => ['role' => 'employee'], $storekeeper->id => ['role' => 'storekeeper'],
            ] + ($i === 0 ? [$driver->id => ['role' => 'employee']] : []));

            $showroom = $branch->locations()->create(['type' => 'showroom', 'code' => 'SR1', 'name' => 'المعرض']);
            $branch->locations()->create(['type' => 'warehouse', 'code' => 'WH1', 'name' => 'المستودع الرئيسي', 'is_sellable' => false]);
            $branch->locations()->create(['type' => 'warehouse', 'code' => 'WH2', 'name' => 'مستودع المرتجعات', 'is_sellable' => false]);

            foreach ($departments as $d => $deptName) {
                $branch->departments()->create(['code' => 'D'.($d + 1), 'name' => $deptName, 'location_id' => $showroom->id]);
            }

            $cash = FinancialAccount::create([
                'establishment_id' => $est->id, 'branch_id' => $branch->id, 'type' => 'cash', 'name' => 'نقدية '.$name,
            ]);

            foreach ([1, 2] as $n) {
                $register = CashRegister::create([
                    'branch_id' => $branch->id, 'location_id' => $showroom->id, 'cash_account_id' => $cash->id,
                    'code' => 'POS'.$n, 'name' => 'صندوق '.$n,
                    'department_id' => $branch->departments()->where('code', 'D'.$n)->value('id') ?? $branch->departments()->value('id'),
                ]);
                PaymentTerminal::create([
                    'branch_id' => $branch->id, 'cash_register_id' => $register->id,
                    'settlement_account_id' => $n === 1 ? $bank->id : $bank2->id,
                    'name' => 'جهاز مدى '.$n, 'terminal_id' => sprintf('6%07d', $i * 10 + $n),
                    'merchant_id' => '80012345'.$i, 'provider' => $n === 1 ? 'Geidea' : 'NeoLeap',
                    // الجهاز الأول مربوط بالمحاكي للتجربة، والثاني يدوي
                    'integration' => $n === 1 ? 'integrated' : 'manual',
                    'driver' => $n === 1 ? 'simulator' : 'neoleap',
                    'connection' => $n === 1 ? ['mode' => 'tcp', 'host' => '192.168.1.5'.$n, 'port' => 6000] : null,
                    'serial_number' => 'SN-'.$code.'-'.$n, 'fee_percent' => 0.8,
                ]);
            }
        }

        $this->seedCatalog($est);
        $this->seedParties($est);
        $this->seedStockOrders($est, $owner);
        $this->seedPurchasesAndExpenses($est, $owner);
        $this->seedTodayMovements($est, $owner);

        if (! $this->brief()) {
            $this->seedSalesHistory($cashier);
            $this->seedTransfers($owner);
            $this->seedAccountTransfers($owner);
            $this->seedHr($est, $owner, [$cashier, $employee, $storekeeper]);
            // مخصص نهاية الخدمة مرحّل حتى الشهر الماضي (الخدمة السابقة افتتاحي)، والشهر الحالي يترحّل من الشاشة
            app(EndOfServiceService::class)->accrue($est->id, now(config('app.display_timezone'))->subMonthNoOverflow()->format('Y-m'), $owner);
            $this->seedTargets($est);
            $this->seedCounts($est, $owner);
            $this->seedPurchaseReturn($est, $owner);
            $this->seedPromotions($est, $owner, $cashier);
            $this->seedAssets($est, $owner);
            $this->seedPrepayments($est, $owner, $cashier);
            $this->seedQuotations($est, $owner, $cashier);
            $this->seedPriceLists($est, $cashier);
            $this->seedPurchaseOrders($est, $owner);
            $this->seedPurchaseRequests($est, $owner);
            $this->seedInvoiceRequests($est, $cashier, $employee);
            $this->seedTransferRequests($est, $owner, $employee);
            $this->seedSerials($est, $owner, $cashier);
            $this->seedImportedSalesHistory($est);
            $this->seedBundles($est, $cashier);
            $this->seedGiftCards($est, $owner, $cashier);
            $this->seedDigital($est, $owner);
            $this->seedOnlineStore($est, $cashier);
            $this->seedWorkOrders($est, $owner, $cashier);
            $this->seedRentals($est, $owner);
            $this->seedInfluencers($est, $owner);
            $this->seedStoreBanners($est);
            $this->seedStoreStats($est);
        }
        // الماركات (المتغيرات تاخذ ماركة الأب)
        foreach (['1001' => 'Anker', '1002' => 'Anker', '1003' => 'Baseus', 'KIT-CHARGE' => 'Anker', '1004' => 'Philips', 'PHONE-A15' => 'Samsung', 'SHOE' => 'Adidas', 'DATES-1KG' => 'تمور القصيم'] as $sku => $brand) {
            if ($p = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', $sku)->first()) {
                $id = Brand::resolve($est->id, $brand);
                Product::withTemplates()->where('id', $p->id)->orWhere('parent_id', $p->id)->update(['brand_id' => $id]);
            }
        }

        // رموز للأطراف التجريبية اللي انضافت بدون رمز (C-/S- بالتسلسل)
        foreach (['C-' => true, 'S-' => false] as $prefix => $customer) {
            $n = Party::where('establishment_id', $est->id)->where('code', 'like', $prefix.'%')->count();
            Party::where('establishment_id', $est->id)->whereNull('code')->where($customer ? 'is_customer' : 'is_supplier', true)->orderBy('id')->get()
                ->each(function ($p) use ($prefix, &$n) {
                    do {
                        $code = $prefix.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
                    } while (Party::where('establishment_id', $p->establishment_id)->where('code', $code)->exists());
                    $p->update(['code' => $code]);
                });
        }

        // أعياد ميلاد تجريبية: عميل اليوم، وعميل بعد 3 أيام، وعميل بعد 20 يوم
        $tzNow = now(config('app.display_timezone'));
        Party::where('establishment_id', $est->id)->where('is_customer', true)->where('kind', 'individual')->whereNotNull('phone')->where('name', 'not like', 'عميل نقدي%')->orderBy('id')->limit(3)->get()
            ->each(fn ($c, $i) => $c->update(['birth_date' => $tzNow->copy()->addDays([0, 3, 20][$i])->subYears([29, 35, 41][$i])->toDateString()]));
        $this->brief() || app(Loyalty::class)->birthdayGifts($est->id); // عميل اليوم ياخذ هدية الولاء (قيدها ينبني مع rebuild تحت)

        // حقول إضافية تجريبية: بلد المنشأ للأصناف، ومصدر العميل، ومندوب المورد
        $origin = CustomField::create(['establishment_id' => $est->id, 'entity' => 'product', 'label' => 'بلد المنشأ', 'type' => 'select', 'options' => ['الصين', 'السعودية', 'ألمانيا', 'كوريا', 'فيتنام'], 'show_in_list' => true, 'sort' => 1]);
        foreach (['1001' => 'الصين', '1002' => 'الصين', '1003' => 'الصين', '1004' => 'ألمانيا', 'PHONE-A15' => 'كوريا', 'SHOE' => 'فيتنام', 'DATES-1KG' => 'السعودية'] as $sku => $country) {
            Product::withTemplates()->where('establishment_id', $est->id)->where('sku', (string) $sku)->update(['custom_fields' => json_encode([$origin->id => $country], JSON_UNESCAPED_UNICODE)]);
        }
        $source = CustomField::create(['establishment_id' => $est->id, 'entity' => 'customer', 'label' => 'عرفنا من', 'type' => 'select', 'options' => ['زيارة للمحل', 'إنستقرام', 'سناب شات', 'توصية عميل', 'قوقل'], 'show_in_list' => true, 'sort' => 1]);
        CustomField::create(['establishment_id' => $est->id, 'entity' => 'supplier', 'label' => 'المندوب', 'type' => 'text', 'show_in_list' => true, 'sort' => 1]);
        Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('id')->limit(4)->get()
            ->each(fn ($c, $i) => $c->update(['custom_fields' => [$source->id => $source->options[$i % 5]]]));

        // مكتبات المنتجات الجاهزة (TAS-2978)، ومكتبة البقالة مفعّلة للمتجر التجريبي
        $this->call(ProductLibrarySeeder::class);
        app(ProductLibrary::class)->enable($est->refresh(), \App\Models\ProductLibrary::where('key', 'grocery')->firstOrFail());

        // القيود التلقائية + المخزون الافتتاحي (أرصدة أُضيفت بدون حركات)
        app(Ledger::class)->rebuild($est->id);
        if (! $this->brief()) {
            $this->seedBudget($est, $owner);
            $this->seedDiscountCards($est, $owner);
        }

        $this->seedPlatform($est);

        // حساب الفحص الآلي (سكربتات اللقطات)، حتى لا يتغير حساب المدير الذي يجرب به صاحب المشروع
        if (! $this->brief()) {
            $qa = User::create(['establishment_id' => $est->id, 'name' => 'حساب الفحص', 'email' => 'qa@lfeen.test', 'role' => 'owner', 'password' => 'Qa@12345']);
            Branch::where('establishment_id', $est->id)->get()->each(fn ($b) => $b->users()->attach($qa->id, ['role' => 'owner']));
        }
    }

    /** المنصة: المنشأة التجريبية على الاشتراك الكامل (سنوي مدفوع، والضمان ساري)، ومتجر جديد بانتظار الدفع، ومشرف للمنصة */
    private function seedPlatform(Establishment $est): void
    {
        Plan::seedDefaults();
        $plan = Plan::current();
        Subscription::query()->updateOrCreate(['establishment_id' => $est->id], [
            'plan_id' => $plan->id, 'status' => 'active', 'cycle' => 'yearly', 'ends_at' => now()->addYear(), 'started_at' => now(),
        ]);
        SubscriptionPayment::create([
            'establishment_id' => $est->id, 'plan_id' => $plan->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => $plan->price_yearly,
            'method' => 'transfer', 'reference' => 'TRX-1001', 'period_from' => now(), 'period_to' => now()->addYear(),
        ]);
        app(StoreProvisioner::class)->create([
            'store_name' => 'بقالة النخيل', 'owner_name' => 'سعد الحربي', 'email' => 'trial@lfeen.test', 'phone' => '0551234567',
            'password' => 'Trial@123', 'city' => 'جدة',
        ], $plan);
        PlatformAdmin::query()->firstOrCreate(['email' => 'platform@lfeen.test'], ['name' => 'مشرف المنصة', 'password' => 'Platform@123']);
        $this->seedRestaurant($plan);
        if (! app()->runningUnitTests()) {
            $this->seedAddonPricing($est); // الاختبارات تفترض الإضافات مجانية
        }
    }

    /**
     * نماذج تسعير الإضافات (TAS-2882): الموارد البشرية لمرة واحدة، ومعاينة الأسعار شهري/سنوي مع تجربة، والمحاسبة سنوي،
     * والسياحة شهري بتجربة 7 أيام. والمنشأة الرئيسية اشترت ما يلزمها، فتبقى كل شاشاتها، وتظهر في السجل وتقرير الإيراد.
     */
    private function seedAddonPricing(Establishment $est): void
    {
        foreach ([
            'hr' => ['model' => 'once', 'price_once' => 990],
            'price_checker' => ['model' => 'recurring', 'price_monthly' => 49, 'price_yearly' => 490, 'trial_days' => 14],
            'accounting' => ['model' => 'recurring', 'price_yearly' => 1200],
            'tourist' => ['model' => 'recurring', 'price_monthly' => 29, 'trial_days' => 7],
        ] as $key => $row) {
            AddonPrice::query()->updateOrCreate(['addon_key' => $key], $row + ['price_once' => 0, 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 0]);
        }
        $n = 0;
        $pay = function (string $key, string $cycle, float $amount, $at, string $source = 'owner') use ($est, &$n) {
            $n++;

            return OnlinePayment::create([
                'establishment_id' => $est->id, 'purpose' => 'addon', 'addon_key' => $key, 'cycle' => $cycle, 'amount' => $amount, 'currency' => 'SAR',
                'method' => 'card', 'recurring' => $source === 'renewal', 'merchant_reference' => 'ADD-DEMO-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'gateway_id' => 'DEMO'.$n, 'status' => 'paid', 'result_code' => '000.100.110', 'brand' => 'VISA', 'last4' => '1111',
                'source' => $source, 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ]);
        };
        $sub = fn (string $key, array $row) => AddonSubscription::query()->updateOrCreate(['establishment_id' => $est->id, 'addon_key' => $key], $row);
        $log = fn (string $key, string $event, array $x) => AddonEvent::create(['establishment_id' => $est->id, 'addon_key' => $key, 'event' => $event] + $x);

        $p = $pay('hr', 'once', 990, now()->subDays(75));
        $sub('hr', ['cycle' => 'once', 'price' => 990, 'started_at' => $p->paid_at, 'ends_at' => null, 'auto_renew' => false]);
        $log('hr', 'purchased', ['cycle' => 'once', 'amount' => 990, 'online_payment_id' => $p->id, 'created_at' => $p->paid_at]);

        $start = now()->subDays(80);
        $log('price_checker', 'trial', ['cycle' => 'trial', 'ends_at' => $start->copy()->addDays(14), 'created_at' => $start]);
        foreach ([0, 1, 2] as $i) {
            $at = $start->copy()->addDays(14)->addMonthsNoOverflow($i);
            $p = $pay('price_checker', 'monthly', 49, $at, $i ? 'renewal' : 'owner');
            $log('price_checker', $i ? 'renewed' : 'subscribed', ['cycle' => 'monthly', 'amount' => 49, 'ends_at' => $at->copy()->addMonthNoOverflow(), 'online_payment_id' => $p->id, 'created_at' => $at]);
        }
        $sub('price_checker', ['cycle' => 'monthly', 'price' => 49, 'started_at' => $start->copy()->addDays(14), 'ends_at' => $at->copy()->addMonthNoOverflow(), 'trial_ends_at' => $start->copy()->addDays(14), 'auto_renew' => true]);

        $p = $pay('accounting', 'yearly', 1200, now()->subDays(40));
        $sub('accounting', ['cycle' => 'yearly', 'price' => 1200, 'started_at' => $p->paid_at, 'ends_at' => $p->paid_at->copy()->addYear(), 'auto_renew' => true]);
        $log('accounting', 'subscribed', ['cycle' => 'yearly', 'amount' => 1200, 'ends_at' => $p->paid_at->copy()->addYear(), 'online_payment_id' => $p->id, 'created_at' => $p->paid_at]);

        $sub('tourist', ['cycle' => 'trial', 'price' => 0, 'started_at' => now()->subDays(5), 'ends_at' => now()->addDays(2), 'trial_ends_at' => now()->addDays(2), 'auto_renew' => false]);
        $log('tourist', 'trial', ['cycle' => 'trial', 'ends_at' => now()->addDays(2), 'created_at' => now()->subDays(5)]);

        $sub('loyalty', ['cycle' => 'free', 'price' => 0, 'started_at' => now()->subDays(90)]);
        $log('loyalty', 'activated', ['cycle' => 'free', 'created_at' => now()->subDays(90)]);
    }

    /** مطعم للتجربة (restaurant@lfeen.test): قائمة طعام، وطلب مفتوح على طاولة 3 وطلب سفري في المطبخ */
    private function seedRestaurant(Plan $plan): void
    {
        $owner = app(StoreProvisioner::class)->create([
            'store_name' => 'مطعم الديرة', 'owner_name' => 'ماجد العتيبي', 'email' => 'restaurant@lfeen.test', 'phone' => '0559876543',
            'password' => 'Food@1234', 'business_mode' => 'restaurant',
        ], $plan, 'yearly', 365);
        $est = $owner->establishment;
        $est->update(['vat_number' => '311122233300003', 'cr_number' => '4030123456']);
        $menu = [
            'الأطباق الرئيسية' => [['برجر لحم', 32], ['برجر دجاج', 28], ['مندي لحم', 65], ['كبسة دجاج', 38], ['شاورما عربي', 22]],
            'المقبلات والسلطات' => [['بطاطس مقلية', 9], ['حمص', 12], ['سلطة فتوش', 14], ['سمبوسة (6 حبات)', 15]],
            'المشروبات الساخنة' => [['شاي', 5], ['قهوة عربية', 8], ['كابتشينو', 14], ['لاتيه', 15]],
            'المشروبات الباردة' => [['عصير برتقال', 12], ['ليمون بالنعناع', 13], ['مياه', 2], ['مشروب غازي', 4]],
            'الحلويات' => [['كنافة', 18], ['أم علي', 16], ['تشيز كيك', 19]],
        ];
        $sku = 5000;
        $ids = [];
        foreach ($menu as $cat => $items) {
            $category = Category::where(['establishment_id' => $est->id, 'name' => $cat])->first();
            foreach ($items as [$name, $price]) {
                $ids[$name] = Product::create(['establishment_id' => $est->id, 'category_id' => $category->id, 'sku' => (string) ++$sku, 'name' => $name, 'type' => 'made', 'price' => $price, 'cost' => round($price * 0.35, 2)])->id;
            }
        }
        // قائمة الطعام: الأسماء بالإنجليزية، ووصف وشارات وسعرات لبعض الأصناف
        foreach (['الأطباق الرئيسية' => 'Main dishes', 'المقبلات والسلطات' => 'Starters & salads', 'المشروبات الساخنة' => 'Hot drinks', 'المشروبات الباردة' => 'Cold drinks', 'الحلويات' => 'Desserts'] as $ar => $en) {
            Category::where(['establishment_id' => $est->id, 'name' => $ar])->update(['name_en' => $en]);
        }
        $menuEn = [
            'برجر لحم' => ['Beef burger', ['chef'], 720, 'لحم بقري مشوي مع خس وطماطم وصوص البيت', 'Grilled beef with lettuce, tomato and house sauce'],
            'برجر دجاج' => ['Chicken burger', ['new'], 610, 'صدر دجاج مقرمش مع مايونيز وخيار مخلل', 'Crispy chicken breast with mayo and pickles'],
            'مندي لحم' => ['Lamb mandi', ['chef'], 1150, 'لحم ضأن مطهو ببطء على أرز مندي مدخّن', 'Slow-cooked lamb on smoked mandi rice'],
            'كبسة دجاج' => ['Chicken kabsa', [], 890, 'أرز بالبهارات مع نصف دجاجة ومكسرات', 'Spiced rice with half a chicken and nuts'],
            'شاورما عربي' => ['Arabic shawarma', ['spicy'], 540, null, null],
            'بطاطس مقلية' => ['French fries', ['vegetarian'], 320, null, null],
            'حمص' => ['Hummus', ['vegan', 'healthy'], 250, null, null],
            'سلطة فتوش' => ['Fattoush salad', ['vegan', 'healthy'], 180, null, null],
            'سمبوسة (6 حبات)' => ['Sambousa (6 pcs)', [], 420, null, null],
            'شاي' => ['Tea', [], 5, null, null], 'قهوة عربية' => ['Arabic coffee', [], 10, null, null], 'كابتشينو' => ['Cappuccino', [], 130, null, null], 'لاتيه' => ['Latte', [], 190, null, null],
            'عصير برتقال' => ['Orange juice', ['healthy'], 110, 'برتقال طازج يُعصر عند الطلب', 'Fresh oranges squeezed to order'],
            'ليمون بالنعناع' => ['Mint lemonade', ['new'], 120, null, null], 'مياه' => ['Water', [], 0, null, null], 'مشروب غازي' => ['Soft drink', [], 140, null, null],
            'كنافة' => ['Kunafa', ['chef'], 480, null, null], 'أم علي' => ['Om Ali', [], 430, null, null], 'تشيز كيك' => ['Cheesecake', ['new'], 400, null, null],
        ];
        foreach ($menuEn as $name => [$en, $tags, $cal, $desc, $descEn]) {
            Product::whereKey($ids[$name])->update(['name_en' => $en, 'menu_tags' => $tags ? json_encode($tags) : null, 'calories' => $cal ?: null, 'description' => $desc, 'description_en' => $descEn]);
        }
        // أقسام المطبخ: المشروبات والحلويات لكل منهما تذكرة وشاشة، والباقي للمطبخ العام
        foreach (['المشروبات' => ['المشروبات الساخنة', 'المشروبات الباردة'], 'الحلويات' => ['الحلويات']] as $n => $cats) {
            $st = KitchenStation::create(['establishment_id' => $est->id, 'name' => $n, 'sort' => count($cats)]);
            Category::where('establishment_id', $est->id)->whereIn('name', $cats)->update(['kitchen_station_id' => $st->id]);
        }
        // خامات مخزنية لا تُباع وحدها، يخصمها خيارا «جبن شيدر» و«لحم إضافي» عن كل برجر
        $parts = [];
        foreach ([['شريحة جبن شيدر', 0.8, 'جبن شيدر'], ['قطعة لحم برجر', 6, 'لحم إضافي']] as [$name, $cost, $opt]) {
            $parts[$opt] = Product::create(['establishment_id' => $est->id, 'sku' => (string) ++$sku, 'name' => $name, 'type' => 'stock', 'price' => 0, 'cost' => $cost, 'is_sellable' => false]);
        }
        // إضافات الأصناف: حجم المشروب الساخن (إجباري)، وإضافات البرجر (اختيارية)
        $mods = [];
        foreach ([
            ['حجم المشروب', 1, 1, [['صغير', 0, true, 'Small'], ['وسط', 3, false, 'Medium'], ['كبير', 5, false, 'Large']], ['قهوة عربية', 'كابتشينو', 'لاتيه'], 'Drink size'],
            ['إضافات البرجر', 0, 3, [['جبن شيدر', 3, false, 'Cheddar cheese'], ['لحم إضافي', 8, false, 'Extra patty'], ['صوص حار', 1, false, 'Hot sauce'], ['بدون بصل', 0, false, 'No onion']], ['برجر لحم', 'برجر دجاج'], 'Burger extras'],
        ] as $n => [$name, $min, $max, $opts, $for, $nameEn]) {
            $g = ModifierGroup::create(['establishment_id' => $est->id, 'name' => $name, 'name_en' => $nameEn, 'min_select' => $min, 'max_select' => $max, 'sort' => $n + 1]);
            foreach ($opts as $k => $o) {
                $mods[$o[0]] = $g->options()->create(['name' => $o[0], 'name_en' => $o[3] ?? null, 'price' => $o[1], 'is_default' => $o[2] ?? false, 'sort' => $k + 1,
                    'product_id' => ($parts[$o[0]] ?? null)?->id, 'quantity' => isset($parts[$o[0]]) ? 1 : null])->id;
            }
            $g->products()->sync(array_map(fn ($x) => $ids[$x], $for));
        }
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->first();
        foreach ($parts as $part) {
            app(StockService::class)->move($register->location_id, $part, 200, 'manual_fill', null, $owner, (float) $part->cost);
        }
        // المنيو الإلكتروني بطرق الطلب الأربع
        MenuOrdering::save($register->branch, [
            'dine_in' => ['on' => true, 'minutes' => 15, 'timing' => 'now', 'seating' => ['families', 'individuals'], 'sessions' => ['open', 'private'], 'guests' => true, 'max_guests' => 12],
            'pickup' => ['on' => true, 'minutes' => 20, 'timing' => 'both'],
            'curbside' => ['on' => true, 'minutes' => 20, 'timing' => 'now', 'fields' => ['model' => 'required', 'color' => 'required', 'plate' => 'required', 'spot' => 'optional']],
            'delivery' => ['on' => true, 'minutes' => 45, 'timing' => 'both', 'fee' => 15, 'min' => 40, 'area' => 'أحياء شمال الرياض', 'zones' => [
                ['name' => 'القريبة', 'shape' => 'circle', 'radius' => 4, 'fee' => 10],
                ['name' => 'شمال الرياض', 'shape' => 'polygon', 'points' => [[24.80, 46.58], [24.86, 46.58], [24.86, 46.72], [24.80, 46.72]], 'fee' => 20, 'min' => 60],
            ]],
            'schedule' => ['slot' => 30, 'days' => 3, 'lead' => 30, 'capacity' => 6, 'hours' => true],
            'lat' => 24.7743, 'lng' => 46.6389,
        ]);
        $this->seedDiningLayout($register->branch);
        $table = DiningTable::where(['branch_id' => $register->branch_id, 'name' => 'طاولة 3'])->first();
        $orders = app(RestaurantOrders::class);
        $orders->save($owner, $register, ['service' => 'dine_in', 'table_id' => $table->id, 'guests' => 4, 'total' => 159, 'items' => [
            ['product_id' => $ids['مندي لحم'], 'quantity' => 1], ['product_id' => $ids['برجر لحم'], 'quantity' => 2, 'modifiers' => [$mods['جبن شيدر'], $mods['بدون بصل']]], ['product_id' => $ids['عصير برتقال'], 'quantity' => 2],
        ]]);
        $orders->save($owner, $register, ['service' => 'takeaway', 'total' => 53, 'items' => [['product_id' => $ids['شاورما عربي'], 'quantity' => 2], ['product_id' => $ids['بطاطس مقلية'], 'quantity' => 1]]]);
        if (! $this->brief()) {
            $this->seedDeliveryApps($owner, $register, $ids);
        }
    }

    /** سجل مبيعات مستورد لـ 24 شهرًا (حتى الشهر الماضي) بأنماط موسمية مختلفة — لتجربة موسمية المبيعات */
    private function seedImportedSalesHistory(Establishment $est): void
    {
        $tz = config('app.display_timezone');
        // [الاسم => [المتوسط الشهري, [الشهر => المعامل]]]
        $patterns = [
            'شماغ' => [180, [11 => 2.4, 12 => 2.8, 1 => 2.2, 2 => 1.4, 6 => 0.4, 7 => 0.3, 8 => 0.4]],
            'غلاية كهربائية' => [85, [11 => 1.6, 12 => 2.0, 1 => 1.8, 6 => 0.5, 7 => 0.5]],
            'تيشيرت قطن' => [240, [5 => 1.5, 6 => 2.1, 7 => 2.3, 8 => 1.8, 12 => 0.4, 1 => 0.4]],
            'حذاء رياضي' => [70, [8 => 2.6, 9 => 2.2, 1 => 1.3, 3 => 0.6, 4 => 0.6]],
            'سلة هدية منزلية' => [50, [12 => 2.5, 1 => 2.2, 4 => 1.6, 7 => 0.4]],
            'تمر سكري 1 كجم' => [320, [9 => 0.6, 10 => 0.7]], // + موسم رمضان الفعلي (تحت)
            'سماعة بلوتوث' => [120, [11 => 1.9, 12 => 1.3, 3 => 0.7]],
            'كيبل USB-C' => [360, []],
        ];
        $ids = Product::where('establishment_id', $est->id)->whereNull('parent_id')->whereIn('name', array_keys($patterns))->pluck('id', 'name');
        $start = now($tz)->startOfMonth()->subMonthsNoOverflow(24);
        $rows = [];
        mt_srand(27);
        foreach ($patterns as $name => [$base, $factors]) {
            if (! isset($ids[$name])) {
                continue;
            }
            for ($d = $start, $i = 0; $i < 24; $i++, $d = $d->copy()->addMonthNoOverflow()) {
                // نمو بسيط سنويًا + تفاوت ±12%
                $q = $base * ($factors[(int) $d->format('n')] ?? 1) * (1 + $i * 0.006) * (0.88 + mt_rand(0, 24) / 100);
                if ($name === 'تمر سكري 1 كجم') {
                    $q *= 1 + 1.6 * HijriSeasons::share('ramadan', $d->format('Y-m'));
                }
                $rows[] = ['establishment_id' => $est->id, 'product_id' => $ids[$name], 'location_id' => null, 'month' => $d->format('Y-m'),
                    'quantity' => round($q), 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('sales_history')->insert($rows);
    }

    /** موازنة الأقسام للسنة الحالية: أرقام الشهر الحالي الفعلية كخطة شهرية (مبيعات +12%، مصروفات −5%، مع تفاوت بسيط)، معتمدة */
    private function seedBudget(Establishment $est, User $owner): void
    {
        $tz = config('app.display_timezone');
        $now = now($tz);
        $svc = app(Budgets::class);
        $budget = $svc->create($est->id, ['year' => (int) $now->format('Y'), 'scope' => 'department', 'method' => 'blank', 'name' => 'موازنة الأقسام '.$now->format('Y')], $owner);
        $accounts = $svc->accounts($est->id)->keyBy('id');
        mt_srand(11);
        // الشهر الحالي ناقص: نكبّره لشهر كامل
        $scale = $now->daysInMonth / max(1, (int) $now->format('j'));
        // لكل حساب/قسم: متوسط الأشهر اللي فيها حركة هذه السنة (الشهر الحالي مكبّر لشهر كامل)، والخطة من أول شهر فيه نشاط
        $actual = $svc->actuals($est->id, 'department', $now->copy()->startOfYear()->toDateString(), $now->toDateString());
        $first = 12;
        $cells = [];
        foreach ($actual as $acc => $centers) {
            $factor = $accounts[$acc]->kind === 'income' ? 1.12 : 0.95;
            foreach ($centers as $c => $months) {
                $vals = [];
                foreach ($months as $ym => $v) {
                    $vals[] = $ym === $now->format('Y-m') ? $v * $scale : $v;
                    $first = min($first, (int) substr($ym, 5, 2));
                }
                $avg = array_sum($vals) / count($vals);
                foreach (range(1, 12) as $m) {
                    $cells[(string) $c][$acc][$m] = round($avg * $factor * mt_rand(90, 110) / 100);
                }
            }
        }
        foreach ($cells as $c => $grid) {
            foreach ($grid as $acc => $months) {
                $cells[$c][$acc] = array_filter($months, fn ($m) => $m >= $first, ARRAY_FILTER_USE_KEY);
            }
        }
        foreach ($cells as $c => $grid) {
            $svc->saveCenter($budget, $c, $grid);
        }
        $budget->update(['status' => 'approved', 'approved_by' => $owner->id, 'approved_at' => now()]);
    }

    /** أصول ثابتة: ديكور وأثاث قائم قبل النظام، وأجهزة كاشير وكاميرات مشتراة من البنك، وإهلاك حتى الشهر الماضي */
    /** عربون عملاء (قائم ومنتهي الصلاحية ومستخدم جزئيًا بالرد) + إيجار سنوي وتأمين مدفوعين مقدمًا */
    private function seedPrepayments(Establishment $est, User $owner, User $cashier): void
    {
        $svc = app(PrepaymentService::class);
        $tz = config('app.display_timezone');
        $main = CashRegister::whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('code', 'MAIN'))->first() ?? CashRegister::first();
        $jed = CashRegister::whereHas('branch', fn ($q) => $q->where('code', 'JED'))->first() ?? $main;
        $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('id')->take(3)->get();
        $bank = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->orderBy('id')->first();
        foreach ([
            [0, 1500, 'حجز آيفون 17 برو ماكس 512 — يوصل الأسبوع القادم', 'cash', now($tz)->addDays(14)->toDateString()],
            [1, 4000, 'دفعة مقدمة على توريد 20 شاشة للمكتب', 'transfer', null],
            [2, 250, 'حجز سماعة — العرض القادم', 'cash', now($tz)->subDays(3)->toDateString()],
        ] as [$i, $amount, $purpose, $method, $expires]) {
            if (! isset($customers[$i])) {
                continue;
            }
            $d = $svc->receiveDeposit($main, ['party_id' => $customers[$i]->id, 'amount' => $amount, 'purpose' => $purpose, 'expires_on' => $expires,
                'method' => $method, 'financial_account_id' => $bank?->id, 'reference' => $method === 'transfer' ? 'TRX-88213' : null], $cashier);
            if ($i === 1) {
                $svc->refundDeposit($d, $main, ['amount' => 1000, 'method' => 'transfer', 'financial_account_id' => $bank?->id, 'reference' => 'TRX-88904', 'note' => 'قلّل العميل الكمية'], $owner);
            }
        }
        // عربون استُخدم في فاتورة: الفاتورة النهائية تخصم فاتورة الدفعة المقدمة بسطر مرجعي
        if (isset($customers[0]) && ($product = Product::where('type', 'stock')->orderByDesc('price')->first())) {
            $svc->receiveDeposit($main, ['party_id' => $customers[0]->id, 'amount' => 100, 'purpose' => 'حجز '.$product->name, 'method' => 'cash'], $cashier);
            $price = $product->salePrice(null, $main->branch_id);
            app(SaleService::class)->create($main, ['party_id' => $customers[0]->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'deposit', 'amount' => 100], ['method' => 'cash', 'amount' => round($price - 100, 2)]]], $cashier);
        }
        $landlord = Party::firstOrCreate(['establishment_id' => $est->id, 'code' => 'S-RENT'], ['name' => 'شركة العقارات المتحدة', 'kind' => 'company', 'is_supplier' => true]);
        $svc->createPrepaid($main, ['expense_type' => 'rent', 'description' => 'إيجار معرض العليا — سنة كاملة', 'amount' => 96000, 'months' => 12,
            'start_month' => now($tz)->subMonthsNoOverflow(4)->format('Y-m'), 'party_id' => $landlord->id, 'method' => 'transfer', 'financial_account_id' => $bank?->id, 'reference' => 'عقد 2026/114'], $owner);
        $svc->createPrepaid($jed, ['expense_type' => 'other', 'description' => 'تأمين المخزون ضد الحريق والسرقة — فرع جدة', 'amount' => 3600, 'months' => 6,
            'start_month' => now($tz)->subMonthNoOverflow()->format('Y-m'), 'method' => 'transfer', 'financial_account_id' => $bank?->id, 'reference' => 'POL-55120'], $owner);
    }

    /** عروض أسعار بكل الحالات: مسودة، مرسل، مقبول من الرابط، أمر بيع بعربون، مفوتر، منتهي، مرفوض */
    private function seedQuotations(Establishment $est, User $owner, User $cashier): void
    {
        $svc = app(QuotationService::class);
        $tz = config('app.display_timezone');
        $main = CashRegister::with('branch')->whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('code', 'MAIN'))->first();
        if (! $main) {
            return;
        }
        $stock = DB::table('stock_levels')->where('location_id', $main->location_id)->where('quantity', '>=', 6)->pluck('product_id');
        $products = Product::whereIn('id', $stock)->where('is_active', true)->orderBy('price', 'desc')->take(6)->pluck('id')->values();
        $services = Product::where('establishment_id', $est->id)->where('type', '!=', 'stock')->where('is_active', true)->value('id');
        $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('code', '!=', 'C-0001')->orderBy('id')->get()->values();
        if ($products->count() < 4 || $customers->count() < 3) {
            return;
        }
        $company = $customers->firstWhere('vat_number', '!=', null) ?? $customers[0];
        $make = function (array $items, array $d, User $by) use ($svc, $main, $tz) {
            return $svc->save(null, $d + ['branch_id' => $main->branch_id, 'location_id' => $main->location_id, 'valid_until' => now($tz)->addDays(14)->toDateString(),
                'terms' => "الأسعار شاملة ضريبة القيمة المضافة.\nالعرض صالح 14 يومًا والكميات حسب التوفر وقت التأكيد.\nالتسليم خلال 3 أيام عمل من تأكيد الطلب ودفع العربون.",
                'items' => $items], $by);
        };
        $line = fn (int $i, float $qty, array $x = []) => ['product_id' => $products[$i], 'quantity' => $qty] + $x;

        // مسودة لشركة: أسطر متعددة + خدمة
        $make(array_filter([$line(0, 3), $line(2, 5, ['discount' => 50]), $services ? ['product_id' => $services, 'quantity' => 1, 'description' => 'تركيب وتهيئة في موقع العميل'] : null]),
            ['party_id' => $company->id, 'notes' => 'تجهيز مكتب الإدارة — 3 مواقع عمل'], $owner);
        // مرسل للعميل
        $svc->markSent($make([$line(1, 2), $line(3, 1)], ['party_id' => $customers[1]->id], $cashier));
        // قبِله العميل من الرابط
        $q = $make([$line(2, 2)], ['party_id' => $customers[2]->id], $cashier);
        $svc->markSent($q);
        $svc->accept($q, 'link');
        // أمر بيع قائم بعربون مرتبط (يحجز الكمية)
        $q = $make([$line(0, 1), $line(3, 2)], ['party_id' => $customers[0]->id, 'notes' => 'يستلم من المعرض'], $owner);
        $svc->markSent($q);
        $q = $svc->confirm($q, $owner, now($tz)->addDays(3)->toDateString());
        app(PrepaymentService::class)->receiveDeposit($main, ['party_id' => $customers[0]->id, 'quotation_id' => $q->id, 'amount' => round((float) $q->total * 0.3, 0),
            'purpose' => 'أمر بيع '.$q->order_number, 'method' => 'cash'], $cashier);
        // استلم العميل قطعة من الصنف الثاني (تسليم جزئي) والباقي محجوز
        $svc->invoice($q, $main, ['method' => 'cash'], $cashier, 'simplified', [$q->items[1]->id => 1]);
        // مفوتر: أمر بعربون ثم فاتورة
        $q = $make([$line(1, 1)], ['party_id' => $customers[1]->id], $cashier);
        $q = $svc->confirm($q, $owner);
        $svc->invoice($q, $main, ['method' => 'card', 'payment_terminal_id' => PaymentTerminal::where('branch_id', $main->branch_id)->where('is_active', true)->get()->first(fn ($t) => ! $t->isIntegrated())?->id], $cashier);
        // منتهي الصلاحية بدون رد
        $q = $make([$line(4 % $products->count(), 2)], ['buyer_name' => 'مؤسسة الأفق للتجارة', 'buyer_phone' => '0559876543'], $cashier);
        $svc->markSent($q);
        $q->update(['issued_on' => now($tz)->subDays(20)->toDateString(), 'valid_until' => now($tz)->subDays(6)->toDateString(), 'sent_at' => now()->subDays(20)]);
        // مرفوض
        $q = $make([$line(5 % $products->count(), 1)], ['party_id' => $customers[2]->id], $cashier);
        $svc->markSent($q);
        $svc->reject($q, 'السعر أعلى من المنافس');
    }

    private function seedAssets(Establishment $est, User $owner): void
    {
        $svc = app(FixedAssetService::class);
        $tz = config('app.display_timezone');
        $lastMonth = now($tz)->subMonthNoOverflow()->startOfMonth();
        $bankId = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->orderBy('id')->value('id');
        $dept = fn (string $branch, int $n) => Branch::where('code', $branch)->first()->departments()->orderBy('id')->skip($n)->value('id');
        foreach ([
            ['ديكور وواجهة المعرض — العليا', 'improvements', 'MAIN', 0, '2024-03-01', 85000, 0, 60, 'opening', 36833.33],
            ['أرفف وطاولات عرض', 'furniture', 'MAIN', 1, '2024-03-01', 24000, 2000, 120, 'opening', 4950],
            ['ديكور فرع جدة', 'improvements', 'JED', 0, '2025-06-01', 60000, 0, 60, 'opening', 17000],
            ['أجهزة كاشير ونقاط بيع (3)', 'equipment', 'MAIN', 0, $lastMonth->copy()->subMonthNoOverflow()->addDays(4)->toDateString(), 9600, 0, 48, 'account', 0],
            ['نظام كاميرات مراقبة', 'equipment', 'JED', 0, $lastMonth->copy()->addDays(9)->toDateString(), 7200, 500, 36, 'account', 0],
        ] as [$name, $cat, $branch, $d, $date, $cost, $salvage, $life, $funding, $acc]) {
            $svc->create([
                'name' => $name, 'category' => $cat, 'department_id' => $dept($branch, $d), 'branch_id' => Branch::where('code', $branch)->value('id'),
                'acquired_on' => $date, 'depreciation_start' => $funding === 'opening' ? $lastMonth->copy()->subMonthNoOverflow()->format('Y-m') : substr($date, 0, 7),
                'cost' => $cost, 'vat' => $funding === 'account' ? round($cost * 0.15, 2) : 0, 'salvage_value' => $salvage, 'useful_life_months' => $life,
                'funding' => $funding, 'financial_account_id' => $bankId, 'opening_accumulated' => $acc,
                'supplier_name' => $funding === 'account' ? 'مؤسسة التقنية الحديثة' : null,
            ], $owner);
        }
        $svc->depreciate($est->id, $lastMonth->format('Y-m'), $owner);
    }

    /** عروض: نسبة على تصنيف، اشترِ 2 والثالث مجانًا، ساعة خصم نهاية الأسبوع (مجدولة)، وعرض منتهي؛ وفاتورتين تستخدمها */
    /** أوامر شراء: مستلم جزئيًا، متأخر بانتظار المورد، ومسودة من النواقص */
    /** طلبات شراء داخلية: عاجل بانتظار الاعتماد من الكاشير (من التطبيق)، ومعتمد بكمية مقلّلة جاهز لأمر شراء */
    /** طلبات تحويل: عاجل من التطبيق بانتظار الصرف من مستودع جدة، وآخر مصروف في الطريق */
    private function seedTransferRequests(Establishment $est, User $owner, User $employee): void
    {
        $locs = Location::with('branch')->whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->get();
        $to = $locs->first(fn ($l) => $l->type === 'showroom' && $l->branch->code === 'MAIN');
        $from = $locs->first(fn ($l) => $l->type === 'warehouse' && $l->branch->code !== 'MAIN');
        $mainStore = $locs->first(fn ($l) => $l->type === 'warehouse' && $l->branch->code === 'MAIN');
        if (! $to || ! $from || ! $mainStore) {
            return;
        }
        $avail = fn ($loc) => Product::where('establishment_id', $est->id)->where('type', 'stock')->where('track_batches', false)->where('has_variants', false)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $loc->id)->where('quantity', '>=', 10)->pluck('product_id'))->take(3)->get();
        $svc = app(TransferRequestService::class);
        $p = $avail($from);
        if ($p->count() >= 2) {
            $svc->submit(['from_location_id' => $from->id, 'to_location_id' => $to->id, 'priority' => 'urgent', 'needed_by' => now(config('app.display_timezone'))->addDay()->toDateString(),
                'notes' => 'الرف فاضي والطلب عليه عالي', 'items' => [['product_id' => $p[0]->id, 'quantity' => 6], ['product_id' => $p[1]->id, 'quantity' => 4, 'note' => 'نفس اللون']]], $employee, 'app');
        }
        $q = $avail($mainStore);
        if ($q->count() >= 2) {
            $sent = $svc->submit(['from_location_id' => $mainStore->id, 'to_location_id' => $to->id, 'items' => [['product_id' => $q[0]->id, 'quantity' => 5], ['product_id' => $q[1]->id, 'quantity' => 3]]], $employee, 'app');
            $svc->dispatch($sent->fresh(), $owner, [$sent->items[0]->id => 4], 'الباقي بعد الجرد');
        }
    }

    /** طلبات فواتير من موظف الصالة: محصّل (يوصله إشعار بالفاتورة)، مرفوض، ومعلّق عند الكاشير */
    private function seedInvoiceRequests(Establishment $est, User $cashier, User $employee): void
    {
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $employee->branchIds())->first();
        $products = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register->location_id)->where('quantity', '>', 5)->pluck('product_id'))->take(3)->get();
        if (! $register || $products->count() < 3) {
            return;
        }
        $svc = app(InvoiceRequestService::class);
        $done = $svc->submit($register, ['items' => [['product_id' => $products[0]->id, 'quantity' => 2], ['product_id' => $products[1]->id, 'quantity' => 1]], 'notes' => 'العميل ينتظر عند الكاشير'], $employee);
        $preview = app(SaleService::class)->priceLines($register->branch->establishment, $done->items, $register->branch_id);
        $svc->accept($done, [['method' => 'card', 'amount' => round(array_sum(array_column($preview, 'line_total')), 2), 'payment_terminal_id' => $register->terminals()->value('id')]], $cashier);
        $rej = $svc->submit($register, ['items' => [['product_id' => $products[2]->id, 'quantity' => 1]]], $employee);
        $svc->reject($rej->refresh(), 'الصنف محجوز لطلب عميل آخر', $cashier);
        $svc->submit($register, ['items' => [['product_id' => $products[2]->id, 'quantity' => 2]], 'notes' => 'تغليف هدية'], $employee);
    }

    private function seedPurchaseRequests(Establishment $est, User $owner): void
    {
        $svc = app(PurchaseRequestService::class);
        $cashier = User::where('establishment_id', $est->id)->where('email', 'cashier@lfeen.test')->first() ?? $owner;
        $showroom = Location::whereIn('branch_id', $cashier->branchIds())->where('type', 'showroom')->orderBy('id')->first();
        $p = Product::where('establishment_id', $est->id)->whereIn('name', ['كيبل USB-C', 'سماعة بلوتوث', 'طقم أكواب 6 قطع', 'غلاية كهربائية'])->pluck('id', 'name');
        if (! $showroom || $p->count() < 4) {
            return;
        }
        $svc->submit(['location_id' => $showroom->id, 'priority' => 'urgent', 'needed_by' => now(config('app.display_timezone'))->addDays(2)->toDateString(),
            'notes' => 'العملاء يسألون عنها يوميًا والرف فاضي', 'items' => [
                ['product_id' => $p['كيبل USB-C'], 'quantity' => 30, 'note' => 'أبيض 1 متر'], ['product_id' => $p['سماعة بلوتوث'], 'quantity' => 12],
            ]], $cashier, 'app');
        $r = $svc->submit(['location_id' => $showroom->id, 'notes' => 'لعروض نهاية الأسبوع', 'items' => [
            ['product_id' => $p['طقم أكواب 6 قطع'], 'quantity' => 20], ['product_id' => $p['غلاية كهربائية'], 'quantity' => 10],
        ]], $cashier);
        $svc->approve($r, $owner, [$r->items[0]->id => 15], 'نكتفي بـ15 طقم حاليًا');
    }

    private function seedPurchaseOrders(Establishment $est, User $owner): void
    {
        $svc = app(PurchaseOrderService::class);
        $supplier = Party::where('establishment_id', $est->id)->where('is_supplier', true)->whereNotNull('vat_number')->first();
        $loc = Location::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->where('type', 'warehouse')->orderBy('id')->first();
        $ids = fn (array $names) => Product::where('establishment_id', $est->id)->whereIn('name', $names)->pluck('id', 'name');
        if (! $supplier || ! $loc) {
            return;
        }
        $tz = config('app.display_timezone');
        $p = $ids(['كيبل USB-C', 'شاحن سريع 25 واط', 'سماعة بلوتوث']);
        $po = $svc->save(null, ['party_id' => $supplier->id, 'location_id' => $loc->id, 'order_date' => now($tz)->subDays(6)->toDateString(), 'expected_on' => now($tz)->subDays(1)->toDateString(),
            'payment_terms' => 'آجل 30 يوم', 'supplier_reference' => 'Q-7781',
            'items' => [['product_id' => $p['كيبل USB-C'] ?? 0, 'quantity' => 100], ['product_id' => $p['شاحن سريع 25 واط'] ?? 0, 'quantity' => 40], ['product_id' => $p['سماعة بلوتوث'] ?? 0, 'quantity' => 20]]], $owner);
        $svc->send($po);
        $po->forceFill(['supplier_seen_at' => now()->subDays(5)])->save();
        $first = $po->items->first();
        $svc->receive($po, [$first->id => 60, $po->items[1]->id => 40], ['costs' => [$first->id => round((float) $first->unit_cost * 1.03, 2)], 'supplier_invoice_number' => 'INV-55120', 'purchase_date' => now($tz)->subDays(2)->toDateString()], $owner);

        $h = $ids(['غلاية كهربائية', 'طقم أكواب 6 قطع']);
        $late = $svc->save(null, ['party_id' => $supplier->id, 'location_id' => $loc->id, 'order_date' => now($tz)->subDays(10)->toDateString(), 'expected_on' => now($tz)->subDays(3)->toDateString(),
            'payment_terms' => 'نقدًا عند الاستلام', 'items' => [['product_id' => $h['غلاية كهربائية'] ?? 0, 'quantity' => 24], ['product_id' => $h['طقم أكواب 6 قطع'] ?? 0, 'quantity' => 36]]], $owner);
        $svc->send($late);
        // دفعة مقدمة 30% بتحويل بنكي — تنخصم عند الاستلام
        $reg = CashRegister::where('branch_id', $loc->branch_id)->first() ?? CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->first();
        $bank = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->first();
        if ($reg && $bank && $reg->branch_id === $late->branch_id) {
            $svc->payAdvance($late, ['cash_register_id' => $reg->id, 'method' => 'transfer', 'financial_account_id' => $bank->id, 'reference' => 'TRX-40917',
                'amount' => round($late->total * 0.3, 2), 'note' => 'شرط المورد لحجز الكمية'], $owner);
        }

        $svc->save(null, ['party_id' => $supplier->id, 'location_id' => $loc->id, 'expected_on' => now($tz)->addDays(7)->toDateString(),
            'items' => [['product_id' => $p['سماعة بلوتوث'] ?? 0, 'quantity' => 30]]], $owner);
    }

    /** قائمة الجملة (خصم عام + شرائح كمية + نسبة تصنيف) وقائمة الشركات، ومجموعات عملاء، وفاتورة جملة */
    private function seedPriceLists(Establishment $est, User $cashier): void
    {
        $cat = fn ($name) => Category::where('establishment_id', $est->id)->where('name', $name)->value('id');
        $prod = fn ($name) => Product::where('establishment_id', $est->id)->where('name', $name)->first();
        $wholesale = PriceList::create(['establishment_id' => $est->id, 'name' => 'الجملة', 'code' => 'WHOLESALE', 'adjust_pct' => -8, 'rounding' => 0.5,
            'notes' => 'للتجار ومحلات التجزئة — الدفع نقدًا أو تحويل.']);
        $cable = $prod('كيبل USB-C');
        if ($cable) {
            $carton = $cable->units()->first();
            $wholesale->items()->createMany(array_filter([
                ['product_id' => $cable->id, 'min_quantity' => 1, 'price' => 25],
                ['product_id' => $cable->id, 'min_quantity' => 10, 'price' => 23],
                $carton ? ['product_id' => $cable->id, 'product_unit_id' => $carton->id, 'min_quantity' => 1, 'price' => round((float) $carton->factor * 21, 2)] : null,
            ]));
        }
        if ($c = $cat('أغذية')) {
            $wholesale->items()->create(['category_id' => $c, 'min_quantity' => 1, 'adjust_pct' => -12]);
        }
        // وضع السائح: الأغذية تُستهلك داخل المملكة فتبقى عليها الضريبة
        Category::query()->where('establishment_id', $est->id)->where('name', 'أغذية')->update(['tourist_excluded' => true]);
        if ($shoe = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'SHOE')->first()) {
            $wholesale->items()->create(['product_id' => $shoe->id, 'min_quantity' => 6, 'price' => 199]); // كل المتغيرات من 6 أزواج
        }
        $companies = PriceList::create(['establishment_id' => $est->id, 'name' => 'الشركات', 'code' => 'B2B', 'adjust_pct' => -5, 'with_promotions' => true]);
        if ($p = $prod('سماعة بلوتوث')) {
            $companies->items()->create(['product_id' => $p->id, 'min_quantity' => 5, 'adjust_pct' => -15]);
        }
        $traders = CustomerGroup::create(['establishment_id' => $est->id, 'name' => 'تجار الجملة', 'price_list_id' => $wholesale->id]);
        $b2b = CustomerGroup::create(['establishment_id' => $est->id, 'name' => 'شركات', 'price_list_id' => $companies->id]);
        Party::where('establishment_id', $est->id)->where('is_customer', true)->where('kind', 'company')->update(['customer_group_id' => $b2b->id]);
        $trader = Party::create(['establishment_id' => $est->id, 'kind' => 'company', 'code' => 'C-0010', 'name' => 'مؤسسة النخبة التجارية', 'vat_number' => '312345678900003', 'cr_number' => '4030112233',
            'address' => ['city' => 'جدة', 'district' => 'الروضة', 'street' => 'شارع الأمير سلطان', 'building' => '3580', 'postal_code' => '23435', 'additional_number' => '7712'],
            'is_customer' => true, 'customer_group_id' => $traders->id, 'phone' => '0551234567', 'credit_limit' => 20000]);

        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        if ($register && $cable) {
            app(SaleService::class)->create($register, ['party_id' => $trader->id, 'type' => 'standard',
                'items' => [['product_id' => $cable->id, 'quantity' => 12]], 'payments' => [['method' => 'cash', 'amount' => 300]]], $cashier);
            // خصم 20% فوق حد الكاشير بموافقة مشرف الفرع برمزه
            $approvals = app(PosApprovalService::class);
            [, $token] = $approvals->authorize($register, $cashier, '1234', 20, 0, 'عميل جملة دائم');
            app(SaleService::class)->create($register, ['enforce_discount_limit' => true, 'approval_token' => $token,
                'items' => [['product_id' => $cable->id, 'quantity' => 2, 'discount' => round((float) $cable->price * 2 * 0.2, 2)]], 'payments' => [['method' => 'cash', 'amount' => 300]]], $cashier);
            PosApproval::latest('id')->first()->update(['amount' => round((float) $cable->price * 2 * 0.2, 2)]);
        }
        // سجل الرقابة: صنف انحذف، كمية نقصت، وفاتورة انمسحت في وردية الكاشير
        if ($register && $cable) {
            $base = ['establishment_id' => $est->id, 'cash_register_id' => $register->id, 'register_session_id' => $register->openSession?->id, 'user_id' => $cashier->id];
            $p = (float) $cable->price * 1.15;
            foreach ([
                ['line_removed', $cable->id, $cable->name, 1, $p, 0, null, 95],
                ['qty_reduced', $cable->id, $cable->name, 2, $p * 2, 0, null, 60],
                ['sale_cleared', null, 'عميل نقدي', 5, $p * 5, 2, 'العميل غيّر رأيه', 25],
            ] as $i => [$action, $pid, $item, $qty, $amount, $lines, $reason, $ago]) {
                PosVoid::create($base + ['action' => $action, 'product_id' => $pid, 'item' => $item, 'quantity' => $qty, 'amount' => round($amount, 2),
                    'lines' => $lines, 'reason' => $reason, 'client_id' => 'seed-'.$i, 'occurred_at' => now()->subMinutes($ago)]);
            }
        }
    }

    private function seedPromotions(Establishment $est, User $owner, User $cashier): void
    {
        $cat = fn ($name) => Category::where('establishment_id', $est->id)->where('name', $name)->value('id');
        $prod = fn ($name) => Product::where('establishment_id', $est->id)->where('name', $name)->value('id');
        $base = ['establishment_id' => $est->id, 'created_by' => $owner->id, 'is_active' => true];
        Promotion::create($base + ['name' => 'خصم الإلكترونيات 10%', 'type' => 'percent', 'value' => 10, 'scope' => 'categories', 'category_ids' => [$cat('إلكترونيات')],
            'starts_at' => now()->startOfMonth(), 'ends_at' => now()->endOfMonth()]);
        Promotion::create($base + ['name' => 'اشترِ 2 والثالث مجانًا', 'type' => 'bxgy', 'buy_qty' => 2, 'get_qty' => 1, 'get_percent' => 100, 'scope' => 'products', 'product_ids' => [$prod('طقم أكواب 6 قطع')]]);
        Promotion::create($base + ['name' => 'ساعة الخصم — نهاية الأسبوع', 'type' => 'percent', 'value' => 15, 'scope' => 'categories', 'category_ids' => [$cat('ملابس')],
            'weekdays' => [4, 5], 'time_from' => '16:00', 'time_to' => '18:00', 'starts_at' => now()->addDays(1)->startOfDay()]);
        Promotion::create($base + ['name' => 'اليوم الوطني', 'type' => 'fixed_price', 'value' => 99, 'scope' => 'products', 'product_ids' => [$prod('غلاية كهربائية')],
            'starts_at' => now()->subMonths(2)->startOfMonth(), 'ends_at' => now()->subMonths(2)->startOfMonth()->addDays(3)]);
        // عرض بكود خصم: لا يُطبَّق إلا إذا أدخل الكاشير أو العميل الكود، وله حد استخدام
        Promotion::create($base + ['name' => 'كود العملاء الجدد', 'code' => 'WELCOME10', 'max_uses' => 100, 'type' => 'percent', 'value' => 10, 'scope' => 'all']);

        // شاشة عرض إعلانية للتجربة (TAS-3379): ترحيب، وعرض الإلكترونيات، وقائمة أسعار، ونص ترويجي
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first();
        if ($branch) {
            $screen = DisplayScreens::create($est, $branch, ['name' => 'شاشة الواجهة', 'orientation' => 'landscape', 'lang' => 'both', 'theme' => 'dark']);
            $promo = Promotion::where('establishment_id', $est->id)->where('name', 'خصم الإلكترونيات 10%')->value('id');
            $screen->slides()->createMany([
                ['type' => 'promotion', 'seconds' => 10, 'sort' => 2, 'config' => ['promotion_id' => $promo]],
                ['type' => 'category', 'seconds' => 12, 'sort' => 3, 'config' => ['category_id' => $cat('إلكترونيات'), 'layout' => 'list', 'per_page' => 12]],
                ['type' => 'text', 'seconds' => 8, 'sort' => 4, 'config' => ['title' => 'اطلب عبر التطبيق', 'title_en' => 'Order in the app', 'body' => 'واستلم من الفرع خلال 15 دقيقة', 'body_en' => 'Pick up at the branch in 15 minutes', 'bg' => null]],
            ]);
        }

        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        if ($register) {
            $sales = app(SaleService::class);
            $sales->create($register, ['items' => [['product_id' => $prod('سماعة بلوتوث'), 'quantity' => 1], ['product_id' => $prod('طقم أكواب 6 قطع'), 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 500]]], $cashier);
            $sales->create($register, ['items' => [['product_id' => $prod('شاحن سريع 25 واط'), 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 200]]], $cashier);
        }
    }

    /** مردود جزئي من آخر فاتورة مشتريات (تالف، خصم من رصيد المورد) */
    private function seedPurchaseReturn(Establishment $est, User $owner): void
    {
        $purchase = Purchase::where('establishment_id', $est->id)->where('kind', 'purchase')->with('items')->latest('id')->first();
        $item = $purchase?->items->first();
        if ($item) {
            app(PurchaseService::class)->createReturn($purchase, [
                'lines' => [$item->id => min(2, (float) $item->quantity)], 'reason' => 'damaged', 'refund_method' => 'credit',
                'supplier_reference' => 'CN-2026-118', 'notes' => 'كرتون وصل مكسور',
            ], $owner);
        }
    }

    /** جرد معتمد للمستودع قبل أسبوع (عجز وزيادة)، وجرد مفتوح للمعرض نصه معدود */
    private function seedCounts(Establishment $est, User $owner): void
    {
        $service = app(StockCountService::class);
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first();
        $warehouse = Location::where('branch_id', $branch->id)->where('type', 'warehouse')->first();
        $showroom = Location::where('branch_id', $branch->id)->where('type', 'showroom')->first();

        if ($warehouse) {
            \Illuminate\Support\Carbon::setTestNow(now()->subDays(7)->setTime(21, 0));
            $count = $service->start($warehouse, ['scope' => 'full', 'notes' => 'جرد أسبوعي للمستودع'], $owner);
            $lines = [];
            foreach ($count->items()->get() as $n => $item) {
                $sys = (float) $item->system_quantity;
                $lines[$item->id] = ['qty' => match ($n % 5) {
                    1 => max(0, $sys - 2), 3 => $sys + 1, default => $sys
                }, 'note' => $n % 5 === 1 ? 'كرتون تالف' : null];
            }
            $service->record($count, $lines, $owner);
            \Illuminate\Support\Carbon::setTestNow(now()->addHours(1));
            $service->approve($count, $owner);
            \Illuminate\Support\Carbon::setTestNow();
        }
        if ($showroom) {
            $count = $service->start($showroom, ['scope' => 'full', 'blind' => false, 'notes' => 'جرد نهاية الشهر للمعرض'], $owner);
            $items = $count->items()->get();
            $lines = [];
            foreach ($items->take((int) ceil($items->count() / 2)) as $n => $item) {
                $lines[$item->id] = ['qty' => $n === 0 ? max(0, (float) $item->system_quantity - 1) : (float) $item->system_quantity];
            }
            $service->record($count, $lines, $owner);
        }
    }

    /** هدف الشهر لكل فرع = صافي آخر 30 يوم + 15% مقرّب لأقرب ألف */
    private function seedTargets(Establishment $est): void
    {
        foreach (Branch::where('establishment_id', $est->id)->get() as $branch) {
            $net = (float) Invoice::where('branch_id', $branch->id)->where('status', 'issued')->where('issued_at', '>=', now()->subDays(30))
                ->selectRaw("SUM(CASE WHEN kind = 'sale' THEN total ELSE -total END) t")->value('t');
            SalesTarget::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'month' => now()->format('Y-m'),
                'amount' => max(5000, ceil($net * 1.15 / 1000) * 1000)]);
        }
    }

    /** موظفين بجنسيات ووثائق مختلفة، حضور آخر أسبوعين، إجازات، ومسير الشهر الماضي مصروف */
    private function seedHr(Establishment $est, User $owner, array $users): void
    {
        $tz = config('app.display_timezone');
        $today = now($tz)->startOfDay();
        $main = Branch::where('code', 'MAIN')->first();
        $jed = Branch::where('code', 'JED')->first();
        $dept = fn (Branch $b, int $n) => $b->departments()->orderBy('id')->skip($n)->value('id');
        $hr = app(HrService::class);
        mt_srand(27);

        // [الاسم، الفرع، القسم، الجنسية، الجنس، المسمى، الأساسي، السكن، النقل، تاريخ المباشرة، العمر، انتهاء الإقامة/الهوية بعد كم يوم، الحساب]
        $rows = [
            ['عبدالله محمد القحطاني', $main, 0, 'SA', 'male', 'مدير الفرع', 9000, 2250, 900, '2019-03-01', 38, 900, null],
            ['نورة سعد العتيبي', $main, 0, 'SA', 'female', 'كاشير', 4500, 1125, 450, '2023-06-15', 27, 1200, $users[0]],
            ['محمد أحمد عبدالرحمن', $main, 1, 'EG', 'male', 'موظف صالة', 3200, 800, 300, '2022-01-10', 31, 25, $users[1]],
            ['راجيش كومار', $main, 1, 'IN', 'male', 'أمين مستودع', 2800, 700, 300, '2021-09-05', 35, 140, $users[2]],
            ['خالد يوسف الزهراني', $jed, 0, 'SA', 'male', 'مشرف فرع', 7000, 1750, 700, '2020-11-20', 33, 700, null],
            ['أمل حسن الشهري', $jed, 0, 'SA', 'female', 'كاشير', 4200, 1050, 420, '2024-02-01', 24, 1500, null],
            ['جوزيف سانتوس', $jed, 0, 'PH', 'male', 'موظف مبيعات', 2600, 650, 300, '2025-04-12', 29, -5, null],
            ['أحمد علي اليمني', $main, 0, 'YE', 'male', 'فني صيانة', 3000, 750, 300, '2018-07-01', 42, 50, null],
        ];
        $employees = [];
        foreach ($rows as $n => [$name, $branch, $d, $nat, $gender, $title, $basic, $housing, $transport, $hire, $age, $idDays, $user]) {
            $saudi = $nat === 'SA';
            $employees[] = Employee::create([
                'establishment_id' => $est->id, 'branch_id' => $branch->id, 'department_id' => $dept($branch, $d), 'user_id' => $user?->id,
                'code' => sprintf('EMP-%04d', $n + 1), 'name' => $name, 'gender' => $gender, 'nationality' => $nat,
                'birth_date' => $today->copy()->subYears($age)->subDays(40 * $n)->toDateString(), 'marital_status' => $age > 30 ? 'married' : 'single',
                'phone' => '05'.sprintf('%08d', 51234560 + $n), 'job_title' => $title, 'employment_type' => 'full_time', 'hire_date' => $hire,
                'id_type' => $saudi ? 'national_id' : 'iqama', 'id_number' => ($saudi ? '1' : '2').sprintf('%09d', 34567890 + $n * 1111),
                'id_expiry' => $today->copy()->addDays($idDays)->toDateString(), 'profession_on_iqama' => $saudi ? null : $title,
                'passport_number' => $saudi ? null : 'P'.sprintf('%07d', 4400000 + $n), 'passport_expiry' => $saudi ? null : $today->copy()->addYears(3)->toDateString(),
                'work_permit_expiry' => $saudi ? null : $today->copy()->addDays($idDays)->toDateString(),
                'insurance_provider' => $n % 2 ? 'التعاونية' : 'بوبا العربية', 'insurance_class' => $n === 0 || $n === 4 ? 'A' : 'B',
                'insurance_number' => 'INS-'.(7700 + $n), 'insurance_expiry' => $today->copy()->addDays($n === 3 ? 18 : 200)->toDateString(),
                'gosi_number' => (string) (40010000 + $n), 'gosi_registered' => true,
                'basic_salary' => $basic, 'housing_allowance' => $housing, 'transport_allowance' => $transport,
                'bank_name' => 'مصرف الراجحي', 'iban' => 'SA'.sprintf('%02d', 10 + $n).'80000000608010'.sprintf('%06d', 167500 + $n),
                'annual_leave_days' => $saudi ? 30 : 21, 'shift_start' => $n % 3 === 2 ? '14:00' : '09:00', 'shift_end' => $n % 3 === 2 ? '22:00' : '17:00',
                ...($n === 4 ? ['shift_start' => '08:30', 'shift_end' => '12:30', 'shift2_start' => '16:30', 'shift2_end' => '20:30'] : []), // دوام مقسوم
                'weekly_off' => [5],
            ]);
        }

        // فريق الأقسام: كل موظف عضو في قسمه، والمشرف/المدير مدير قسمه، وفني الصيانة يخدم قسمي الفرع الرئيسي
        foreach ($employees as $e) {
            $e->joinPrimaryDepartment();
            if ($e->department_id && preg_match('/مشرف|مدير/u', (string) $e->job_title)) {
                $e->departments()->updateExistingPivot($e->department_id, ['role' => 'manager']);
                Department::whereKey($e->department_id)->update(['manager_id' => $e->user_id]);
            }
        }
        $tech = collect($employees)->firstWhere('job_title', 'فني صيانة');
        if ($tech && ($other = $dept($main, 1)) && $other !== $tech->department_id) {
            $tech->departments()->syncWithoutDetaching([$other => ['role' => 'member']]);
        }

        // إجازات السنوات السابقة (حتى يكون الرصيد واقعي): كل سنة تترك 5 أيام تُرحَّل، فلا يقع الرصيد على الحافة أول السنة
        // (كانت السنة كاملة، فيوم 1 يناير ينزل رصيد أحد الموظفين تحت إجازة العينة البالغة 10 أيام، TAS-4283)
        foreach ($employees as $e) {
            for ($y = $e->hire_date->year + 1; $y < $today->year; $y++) {
                $from = Carbon::create($y, 7, 1 + $e->id);
                $len = max(1, $e->annual_leave_days - 5);
                $e->leaves()->create(['establishment_id' => $est->id, 'type' => 'annual', 'starts_on' => $from->toDateString(),
                    'ends_on' => $from->copy()->addDays($len - 1)->toDateString(), 'days' => $len,
                    'status' => 'approved', 'decided_by' => $owner->id, 'decided_at' => $from->copy()->subMonth(), 'reason' => 'الإجازة السنوية']);
            }
        }

        // إجازات: سنوية منتهية، مرضية جارية اليوم، وطلب معلّق قادم
        $hr->requestLeave($employees[3], ['type' => 'annual', 'starts_on' => $today->copy()->subDays(40)->toDateString(), 'ends_on' => $today->copy()->subDays(31)->toDateString(), 'reason' => 'زيارة الأهل', 'approve' => true], $owner);
        $hr->requestLeave($employees[5], ['type' => 'sick', 'starts_on' => $today->copy()->subDay()->toDateString(), 'ends_on' => $today->copy()->addDay()->toDateString(), 'reason' => 'تقرير طبي', 'approve' => true], $owner);
        $hr->requestLeave($employees[2], ['type' => 'annual', 'starts_on' => $today->copy()->addDays(10)->toDateString(), 'ends_on' => $today->copy()->addDays(16)->toDateString(), 'reason' => 'إجازة سنوية'], $users[1]);

        // تأشيرات الخروج والعودة: فني الصيانة خارج المملكة الآن (العودة بعد 12 يومًا فتظهر في تنبيهات الوثائق)،
        // وأمين المستودع عاد من تأشيرة إجازته، وموظف المبيعات صدرت له تأشيرة ولم يغادر بعد
        $visa = fn (Employee $e, array $a) => $e->exitVisas()->create($a + ['establishment_id' => $est->id, 'created_by' => $owner->id]);
        $visa($employees[7], ['type' => 'single', 'number' => '6012345871', 'issued_on' => $today->copy()->subDays(9)->toDateString(), 'departs_on' => $today->copy()->subDays(2)->toDateString(), 'duration_days' => 14, 'notes' => 'زيارة عائلية']);
        $visa($employees[3], ['type' => 'single', 'number' => '6012340533', 'issued_on' => $today->copy()->subDays(50)->toDateString(), 'departs_on' => $today->copy()->subDays(41)->toDateString(), 'duration_days' => 12, 'returned_on' => $today->copy()->subDays(30)->toDateString()]);
        $visa($employees[6], ['type' => 'multiple', 'number' => '6012349920', 'issued_on' => $today->copy()->subDays(3)->toDateString(), 'duration_days' => 90]);

        // حضور آخر 14 يوم (بعض التأخير والإضافي، وغياب يوم لموظف)
        $now = now($tz);
        foreach ($employees as $n => $e) {
            for ($back = 13; $back >= 0; $back--) {
                $day = $today->copy()->subDays($back);
                if ($e->isOffDay($day) || ($n === 6 && $back === 4) || ($n === 5 && $back <= 1) || ($n === 7 && $back <= 2)) {
                    continue;
                }
                $periods = [];
                foreach ($e->shiftPeriods($day) as [$start, $end]) { // فترة لكل فترة دوام
                    $in = $start->copy()->addMinutes(mt_rand(0, 9) < 7 ? mt_rand(-12, 8) : mt_rand(15, 45));
                    $out = $end->copy()->addMinutes(mt_rand(0, 9) < 3 ? mt_rand(30, 120) : mt_rand(-5, 10));
                    if ($in->gt($now)) {
                        break;
                    }
                    $periods[] = ['in' => $in->format('H:i'), 'out' => $out->gt($now) ? null : $out->format('H:i')];
                    if (! $periods[array_key_last($periods)]['out']) {
                        break;
                    }
                }
                if ($periods) {
                    $hr->saveDay($e, $day->toDateString(), $periods, null, $owner);
                }
            }
        }

        // سلف: وحدة من الشهر الماضي تُسترد 3 أقساط (أولها في مسير الشهر الماضي)، ووحدة جديدة تبدأ الشهر الجاي
        $advances = app(AdvanceService::class);
        $bankId = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->orderBy('id')->value('id');
        $lastMonth = $today->copy()->subMonthNoOverflow()->startOfMonth();
        $advances->issue($employees[2], ['amount' => 1500, 'installments' => 3, 'start_month' => $lastMonth->format('Y-m'),
            'issued_on' => $lastMonth->copy()->addDays(4)->toDateString(), 'financial_account_id' => $bankId, 'reason' => 'ظرف عائلي'], $owner);
        $advances->issue($employees[1], ['amount' => 2000, 'installments' => 4, 'start_month' => $today->copy()->addMonthNoOverflow()->format('Y-m'),
            'issued_on' => $today->toDateString(), 'financial_account_id' => $bankId, 'reason' => 'رسوم دراسية'], $owner);

        // مسير الشهر الماضي: معتمد ومصروف من البنك
        $run = $hr->generatePayroll($est->id, $today->copy()->subMonthNoOverflow()->format('Y-m'), null, $owner);
        $hr->adjust($run->items()->where('employee_id', $employees[0]->id)->first(), ['additions' => 1500, 'additions_note' => 'مكافأة تحقيق الهدف']);
        $hr->approve($run->fresh(), $owner);
        // الصرف أول الشهر الحالي (مو اليوم) عشان مقارنات اللوحة تكون واقعية
        \Illuminate\Support\Carbon::setTestNow(now()->startOfMonth()->addHours(10));
        $hr->pay($run->fresh(), FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->orderBy('id')->value('id'), $owner);
        \Illuminate\Support\Carbon::setTestNow();
    }

    /** تحويلات بين الحسابات: إيداع نقدية صندوق في البنك، وتحويل بين بنكين برسوم، وواحد ملغي */
    private function seedAccountTransfers(User $owner): void
    {
        $svc = app(AccountTransferService::class);
        $est = $owner->establishment_id;
        $cash = FinancialAccount::where('establishment_id', $est)->where('type', 'cash')->where('balance', '>', 1000)->orderByDesc('balance')->first();
        [$bank, $bank2] = FinancialAccount::where('establishment_id', $est)->where('type', 'bank')->orderBy('id')->take(2)->get()->all() + [null, null];
        if ($cash && $bank) {
            $svc->create(['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 1000, 'reference' => 'DEP-55120', 'notes' => 'إيداع مبيعات نقدية'], $owner);
        }
        if ($bank && $bank2) {
            $svc->create(['from_account_id' => $bank2->id, 'to_account_id' => $bank->id, 'amount' => 2500, 'fee' => 5.75, 'reference' => 'SARIE-88231', 'notes' => 'تجميع الأرصدة في الحساب الجاري'], $owner);
            $wrong = $svc->create(['from_account_id' => $bank->id, 'to_account_id' => $bank2->id, 'amount' => 300, 'notes' => 'تحويل بالخطأ'], $owner);
            $svc->cancel($wrong, $owner, 'الحساب غير صحيح');
        }
    }

    /** تحويلات تجريبية: واحد مستلم بعجز، وواحد بين الفروع بانتظار الاستلام */
    private function seedTransfers(User $owner): void
    {
        $svc = app(StockTransferService::class);
        $locations = Location::with('branch')->where('is_active', true)->get();
        $wh = $locations->firstWhere('type', 'warehouse');
        $showroom = $locations->first(fn ($l) => $l->branch_id === $wh->branch_id && $l->id !== $wh->id && $l->is_sellable);
        $other = $locations->first(fn ($l) => $l->branch_id !== $wh->branch_id && $l->is_sellable);
        $products = Product::where('type', 'stock')->skip(2)->take(3)->get(); // أول صنفين تحت حد الطلب

        $t = $svc->transfer(['from_location_id' => $wh->id, 'to_location_id' => $showroom->id, 'notes' => 'تعبئة رفوف المعرض',
            'items' => $products->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 5])->all()], $owner);
        $svc->receive($t, [$products->first()->id => 4], 'كرتون تالف أثناء النقل', $owner);
        if ($other) {
            $svc->transfer(['from_location_id' => $wh->id, 'to_location_id' => $other->id, 'notes' => 'دعم مخزون الفرع',
                'items' => $products->take(2)->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 6])->all()], $owner);
        }
    }

    /** مشتريات آجلة من المورد ومصروفات للأقسام عشان تقارير الضريبة والأقسام */
    private function seedPurchasesAndExpenses(Establishment $est, User $owner): void
    {
        $purchases = app(PurchaseService::class);
        $supplier = Party::where('establishment_id', $est->id)->where('is_supplier', true)->first();
        $warehouse = $est->locations()->where('type', 'warehouse')->first();
        foreach (Product::where('establishment_id', $est->id)->where('type', 'stock')->take(4)->get()->chunk(2) as $i => $chunk) {
            $purchases->create([
                'party_id' => $supplier->id, 'location_id' => $warehouse->id, 'supplier_invoice_number' => 'SUP-'.(7001 + $i),
                'purchase_date' => now()->subDays(5 - $i * 3)->toDateString(),
                'items' => $chunk->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 20, 'unit_cost' => round((float) $p->cost, 2)])->values()->all(),
            ], $owner);
        }
        $types = ['rent' => 1200, 'salaries' => 2500, 'utilities' => 380, 'marketing' => 250];
        foreach (CashRegister::with('branch')->get() as $k => $register) {
            foreach ($types as $type => $amount) {
                if (($k + strlen($type)) % 2) {
                    continue;
                }
                CashMovement::create([
                    'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id,
                    'direction' => 'out', 'method' => 'transfer', 'amount' => $amount, 'financial_account_id' => FinancialAccount::where('type', 'bank')->value('id'),
                    'reference' => 'TRX-'.rand(10000, 99999), 'category' => 'expense', 'expense_type' => $type,
                    'description' => CashMovement::EXPENSE_TYPES[$type].' — '.$register->branch->name, 'user_id' => $owner->id,
                ]);
            }
        }
    }

    /** أوامر مخزون تجريبية: إنتاج سلال هدايا في كل موقع، تعبئة، وإتلاف */
    private function seedStockOrders(Establishment $est, User $owner): void
    {
        $orders = app(StockOrderService::class);
        $gift = Product::where('establishment_id', $est->id)->where('name', 'سلة هدية منزلية')->first();
        foreach ($est->locations()->get() as $location) {
            $orders->create('production', ['location_id' => $location->id, 'items' => [['product_id' => $gift->id, 'quantity' => 3]], 'notes' => 'تجهيز سلال الموسم'], $owner);
        }
        $warehouse = $est->locations()->where('type', 'warehouse')->first();
        $cable = Product::where('establishment_id', $est->id)->where('name', 'كيبل USB-C')->first();
        $orders->create('fill', ['location_id' => $warehouse->id, 'items' => [['product_id' => $cable->id, 'quantity' => 50, 'unit_cost' => 16]], 'notes' => 'رصيد افتتاحي'], $owner);
        $orders->create('waste', ['location_id' => $warehouse->id, 'reason' => 'damaged', 'items' => [['product_id' => Product::where('name', 'طقم أكواب 6 قطع')->value('id'), 'quantity' => 2]], 'notes' => 'كسر أثناء التفريغ'], $owner);
    }

    /** مبيعات آخر 14 يوم على الصناديق الثانية عشان لوحة المعلومات تبان حيّة */
    /** تعديل أرصدة التجربة بحركات مخزون (يُرحَّل قيدها في إعادة الترحيل) */
    private function adjustStock(\Closure $to, string $reason, ?array $productIds = null): void
    {
        $stock = app(StockService::class);
        $products = Product::whereIn('id', DB::table('stock_levels')->when($productIds, fn ($q) => $q->whereIn('product_id', $productIds))->distinct()->pluck('product_id'))->get()->keyBy('id');
        foreach (DB::table('stock_levels')->when($productIds, fn ($q) => $q->whereIn('product_id', $productIds))->get() as $l) {
            $p = $products[$l->product_id] ?? null;
            $delta = round($to((float) $l->quantity) - (float) $l->quantity, 3);
            if (! $p || $delta == 0) {
                continue;
            }
            if ($p->track_batches || $p->track_serials) {
                DB::table('stock_levels')->where(['location_id' => $l->location_id, 'product_id' => $l->product_id])->update(['quantity' => (float) $l->quantity + $delta]);

                continue;
            }
            $stock->move((int) $l->location_id, $p, $delta, $reason, null, null, (float) $p->cost, true);
        }
    }

    private function seedSalesHistory(User $cashier): void
    {
        $sales = app(SaleService::class);
        $sessions = app(RegisterSessionService::class);
        $products = Product::with('branchPrices')->get();
        $registers = CashRegister::with('terminals')->where('code', 'POS2')->get();
        // رصيد إضافي للتجربة كحركة «تعبئة» بتكلفة الصنف (عشان حساب المخزون يطابق الكميات)؛ المتتبَّع بالدفعات/التسلسلي يزيد مباشرة زي قبل
        $this->adjustStock(fn ($q) => $q + 200, 'manual_fill');
        $individual = Party::where('name', 'محمد العتيبي')->first();
        $company = Party::where('name', 'like', 'شركة الأفق%')->first();
        $bank = FinancialAccount::where('type', 'bank')->first();
        $company->update(['payment_terms_days' => 15, 'statement_token' => 'DemoStatementAlofoq000000000000000000000']);

        foreach ($registers as $register) {
            $session = $sessions->open($register, 300, $cashier);
            for ($i = 0; $i < 22; $i++) {
                $items = $products->random(rand(1, 3))->map(fn ($p) => ['product_id' => $p->id, 'quantity' => rand(1, 3)])->values()->all();
                $total = collect($items)->sum(fn ($it) => $products->firstWhere('id', $it['product_id'])->salePrice(null, $register->branch_id) * $it['quantity']);
                $payments = rand(0, 1)
                    ? [['method' => 'cash', 'amount' => $total]]
                    : [['method' => 'card', 'amount' => $total, 'payment_terminal_id' => $register->terminals->first()->id, 'reference' => (string) rand(100000, 999999)]];
                // بعض الفواتير باسم عملاء: فرد نقدي، وشركة ضريبية نصفها آجل
                $extra = match ($i % 6) {
                    1 => ['party_id' => $individual->id],
                    4 => ['party_id' => $company->id, 'type' => 'standard'],
                    default => [],
                };
                if ($i % 6 === 4) {
                    $payments = [['method' => 'transfer', 'amount' => round($total / 2, 2), 'reference' => 'TRX-'.rand(1000, 9999), 'financial_account_id' => $bank->id], ['method' => 'credit', 'amount' => $total - round($total / 2, 2)]];
                }
                $invoice = $sales->create($register->fresh(['branch.establishment', 'openSession']), ['items' => $items, 'payments' => $payments, ...$extra], $cashier);
                $when = now()->subDays(rand(1, 13))->setTime(rand(10, 22), rand(0, 59));
                $invoice->update(['issued_at' => $when, 'created_at' => $when] + ($invoice->due_date ? ['due_date' => $when->copy()->addDays(15)->toDateString()] : []));
                foreach ($invoice->items()->whereNotNull('warranty_months')->get() as $item) {
                    $item->update(['warranty_ends_on' => $when->copy()->addMonthsNoOverflow((int) $item->warranty_months)->toDateString()]);
                }
                CashMovement::where('source_type', 'invoice')->where('source_id', $invoice->id)->update(['created_at' => $when]);
                LoyaltyTransaction::where('invoice_id', $invoice->id)->update(['created_at' => $when]);
            }
            // آجل قديم على الشركة لأعمار الذمم: واحدة متأخرة ~35 يوم وواحدة أكثر من 90
            foreach ([50, 110] as $ago) {
                $p = $products->where('type', 'stock')->random();
                $amount = round($p->salePrice(null, $register->branch_id), 2);
                $invoice = $sales->create($register->fresh(['branch.establishment', 'openSession']), ['party_id' => $company->id, 'type' => 'standard',
                    'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'credit', 'amount' => $amount]]], $cashier);
                $when = now()->subDays($ago + $register->id)->setTime(11, 30);
                $invoice->update(['issued_at' => $when, 'created_at' => $when, 'due_date' => $when->copy()->addDays(15)->toDateString()]);
            }
            // العميل الفرد يستبدل جزء من نقاطه في آخر فاتورة
            $individual->refresh();
            $loyalty = app(Loyalty::class);
            $p = $products->firstWhere('name', 'سماعة بلوتوث') ?? $products->first();
            $price = $p->salePrice(null, $register->branch_id) * 2;
            $use = $loyalty->redeemable($individual, $price, $register->branch->establishment);
            if ($use > 0) {
                $sales->create($register->fresh(['branch.establishment', 'openSession']), ['party_id' => $individual->id, 'items' => [['product_id' => $p->id, 'quantity' => 2]],
                    'payments' => [['method' => 'points', 'amount' => $use], ['method' => 'cash', 'amount' => round($price - $use, 2)]]], $cashier);
            }
            $sessions->close($session->fresh(), (float) $sessions->summary($session)['expected_cash'], $cashier);
        }
        $loyalty = app(Loyalty::class);
        DB::transaction(fn () => $loyalty->adjust($company->fresh(), 250, 'مكافأة عميل شركات', $cashier));
        // نرجّع بعض الأصناف تحت حد الطلب للتنبيه
        // (برفع حد الطلب فوق الرصيد بدل تخفيض الكمية — من غير فروقات جرد وهمية في الدفاتر)
        DB::table('stock_levels')->whereIn('product_id', $products->take(2)->pluck('id'))->update(['reorder_level' => DB::raw('quantity + 5')]);
    }

    private function seedCatalog(Establishment $est): void
    {
        $catalog = [
            // التصنيفات الفرعية بمسار «أب/فرع» (TAS-2798)
            'إلكترونيات/صوتيات' => [['سماعة بلوتوث', 149]],
            'إلكترونيات/الشحن/شواحن' => [['شاحن سريع 25 واط', 79]],
            'إلكترونيات/الشحن/كيبلات' => [['كيبل USB-C', 29]],
            'أدوات منزلية' => [['غلاية كهربائية', 119], ['طقم أكواب 6 قطع', 59]],
            'ملابس' => [['تيشيرت قطن', 45], ['شماغ', 120]],
        ];
        $locations = $est->locations()->get();
        $sku = 1000;

        foreach ($catalog as $categoryName => $items) {
            $category = null;
            foreach (explode('/', $categoryName) as $part) {
                $category = Category::firstOrCreate(['establishment_id' => $est->id, 'name' => $part], ['parent_id' => $category?->id]);
            }
            foreach ($items as [$name, $price]) {
                $product = Product::create([
                    'establishment_id' => $est->id, 'category_id' => $category->id, 'sku' => (string) ++$sku,
                    'name' => $name, 'price' => $price, 'cost' => round($price * 0.6, 2),
                ]);
                $product->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '628'.str_pad((string) $sku, 10, '0', STR_PAD_LEFT)]);
                foreach ($locations as $location) {
                    $product->locations()->attach($location->id, [
                        'quantity' => $location->type === 'showroom' ? rand(3, 25) : rand(20, 120),
                        'reorder_level' => 5,
                    ]);
                }
            }
        }

        // الضمان: وكلاء + أصناف بضمان على المحل أو الوكيل
        $agent = WarrantyAgent::create([
            'establishment_id' => $est->id, 'name' => 'شركة الإلكترونيات المتحدة', 'brand' => 'سامسونج', 'phone' => '920000123',
            'city' => 'الرياض', 'address' => 'طريق الملك فهد', 'service_center' => 'مركز صيانة سامسونج — طريق الملك فهد، الرياض', 'cr_number' => '1010123456',
        ]);
        $agent2 = WarrantyAgent::create([
            'establishment_id' => $est->id, 'name' => 'مؤسسة الأجهزة المنزلية', 'brand' => 'فيليبس', 'phone' => '0112345678',
            'city' => 'جدة', 'service_center' => 'مركز فيليبس — شارع التحلية، جدة',
        ]);
        Product::where('establishment_id', $est->id)->where('name', 'سماعة بلوتوث')->update(['warranty_months' => 12, 'warranty_by' => 'agent', 'warranty_agent_id' => $agent->id, 'warranty_terms' => 'لا يشمل الكسر أو دخول السوائل']);
        Product::where('establishment_id', $est->id)->where('name', 'غلاية كهربائية')->update(['warranty_months' => 24, 'warranty_by' => 'agent', 'warranty_agent_id' => $agent2->id]);
        Product::where('establishment_id', $est->id)->where('name', 'like', 'شاحن%')->update(['warranty_months' => 6, 'warranty_by' => 'store', 'warranty_terms' => 'استبدال خلال 6 أشهر مع الفاتورة']);

        // صنف مصنّع: سلة هدية = غلاية + طقم أكواب، ينتج بأمر إنتاج
        $gift = Product::create([
            'establishment_id' => $est->id, 'category_id' => Category::where('establishment_id', $est->id)->where('name', 'أدوات منزلية')->value('id'), 'sku' => (string) ++$sku,
            'name' => 'سلة هدية منزلية', 'price' => 229, 'cost' => 0, 'unit' => 'سلة',
        ]);
        $gift->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '628'.str_pad((string) $sku, 10, '0', STR_PAD_LEFT)]);
        $gift->components()->sync(Product::whereIn('name', ['غلاية كهربائية', 'طقم أكواب 6 قطع'])->pluck('id')->mapWithKeys(fn ($id) => [$id => ['quantity' => 1]])->all());

        // وحدات متعددة: الكيبل بالحبة وعلبة 10 وكرتون 50 (الشراء بالكرتون)، والشاحن سعره يختلف في فرع جدة
        $cable = Product::where('establishment_id', $est->id)->where('name', 'كيبل USB-C')->first();
        $box = $cable->units()->create(['establishment_id' => $est->id, 'name' => 'علبة', 'factor' => 10, 'price' => 270, 'barcode' => '6281111000010', 'sort' => 0]);
        $cable->units()->create(['establishment_id' => $est->id, 'name' => 'كرتون', 'factor' => 50, 'price' => 1250, 'cost' => 800, 'barcode' => '6281111000050', 'is_default_purchase' => true, 'sort' => 1]);
        $second = $est->branches()->orderBy('id')->skip(1)->first();
        if ($second) {
            $cable->update(['branch_pricing' => true]);
            $cable->branchPrices()->createMany([
                ['branch_id' => $second->id, 'product_unit_id' => null, 'price' => 32],
                ['branch_id' => $second->id, 'product_unit_id' => $box->id, 'price' => 299],
            ]);
            $charger = Product::where('establishment_id', $est->id)->where('name', 'like', 'شاحن%')->first();
            $charger->update(['branch_pricing' => true]);
            $charger->branchPrices()->create(['branch_id' => $second->id, 'price' => 85]);
        }
        // صنف بمتغيرات: حذاء رياضي (اللون × المقاس) — كل متغير برمز وباركود ورصيد، والمقاس 44 أغلى
        $shoe = Product::create([
            'establishment_id' => $est->id, 'category_id' => Category::where('establishment_id', $est->id)->where('name', 'ملابس')->value('id'), 'sku' => 'SHOE',
            'name' => 'حذاء رياضي', 'price' => 239, 'cost' => 130, 'unit' => 'زوج',
        ]);
        app(VariantService::class)->saveOptions($shoe, [['name' => 'اللون', 'values' => ['أسود', 'أبيض', 'رمادي']], ['name' => 'المقاس', 'values' => ['40', '41', '42', '43', '44']]]);
        $shoe->forceFill(['size_guide' => OptionPresets::guide('shoes')])->save(); // دليل المقاسات (TAS-2872)
        foreach ($shoe->variants()->get() as $i => $v) {
            $v->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '62820000'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT)]);
            if ($v->variant_values['المقاس'] === '44') {
                $v->update(['price' => 259]);
            }
            foreach ($locations as $location) {
                $v->locations()->attach($location->id, ['quantity' => $location->type === 'showroom' ? rand(0, 6) : rand(4, 20), 'reorder_level' => 2]);
            }
        }

        // صنف بدفعات وتاريخ صلاحية: تمر سكري — في المعرض دفعة منتهية ودفعة قريبة ودفعة جديدة، وفي المستودع جديدة
        $dates = Product::create([
            'establishment_id' => $est->id, 'category_id' => Category::firstOrCreate(['establishment_id' => $est->id, 'name' => 'أغذية'])->id, 'sku' => 'DATES-1KG',
            'name' => 'تمر سكري 1 كجم', 'price' => 45, 'cost' => 28, 'unit' => 'علبة', 'track_batches' => true,
        ]);
        $dates->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '6281000777001']);
        $tz = config('app.display_timezone');
        foreach ($locations as $location) {
            $rows = $location->type === 'showroom'
                ? [['L2410', -5, 2], ['L2501', 12, 6], ['L2507', 150, 10]]
                : [['L2507', 150, 40]];
            $dates->locations()->attach($location->id, ['quantity' => array_sum(array_column($rows, 2)), 'reorder_level' => 5]);
            foreach ($rows as [$no, $days, $qty]) {
                StockBatch::create(['product_id' => $dates->id, 'location_id' => $location->id, 'batch_no' => $no.'-'.$location->id,
                    'expires_on' => now($tz)->addDays($days)->toDateString(), 'quantity' => $qty, 'received_on' => now($tz)->subDays(30)->toDateString()]);
            }
        }

        // منتجات موزونة بالكيلو (ملصق الميزان 2 + رقم الصنف 5 خانات + الجرامات): مثلًا 2010240012501 = طماطم 1.250 كجم
        foreach ([['VEG-TOM', 'طماطم', 6.5, 3.9, '1024'], ['NUT-ALM', 'لوز محمص', 89, 61, '2048']] as [$sku, $name, $price, $cost, $plu]) {
            $w = Product::create(['establishment_id' => $est->id, 'category_id' => $dates->category_id, 'sku' => $sku, 'name' => $name,
                'price' => $price, 'cost' => $cost, 'unit' => 'كجم', 'is_weighed' => true, 'scale_code' => $plu]);
            foreach ($locations as $location) {
                $w->locations()->attach($location->id, ['quantity' => 40, 'reorder_level' => 10]);
            }
        }
    }

    /** جوال بأرقام IMEI: 10 قطع مشتراة، 3 مباعة (واحدة لعميل)، 2 في الطريق لمستودع الفرع */
    private function seedSerials(Establishment $est, User $owner, User $cashier): void
    {
        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        $supplier = Party::where('establishment_id', $est->id)->where('is_supplier', true)->first();
        if (! $register || ! $supplier) {
            return;
        }
        $phone = Product::create([
            'establishment_id' => $est->id, 'category_id' => Category::firstOrCreate(['establishment_id' => $est->id, 'name' => 'إلكترونيات'])->id, 'sku' => 'PHONE-A15',
            'name' => 'جوال جالكسي A15 128GB', 'price' => 799, 'cost' => 610, 'unit' => 'حبة', 'track_serials' => true,
            'warranty_months' => 24, 'warranty_by' => 'store',
        ]);
        $phone->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '8806095300015']);
        // IMEI صالحة (رقم التحقق Luhn)
        $imei = function (int $n): string {
            $body = '35693811'.str_pad((string) (420000 + $n), 6, '0', STR_PAD_LEFT);
            $sum = 0;
            foreach (str_split($body) as $i => $d) {
                $d = (int) $d * ($i % 2 ? 2 : 1);
                $sum += $d > 9 ? $d - 9 : $d;
            }

            return $body.((10 - $sum % 10) % 10);
        };
        $serials = array_map($imei, range(1, 10));
        // دفعتين من المصنع (للاستدعاء بالدفعة)
        app(PurchaseService::class)->create(['party_id' => $supplier->id, 'location_id' => $register->location_id, 'supplier_invoice_number' => 'SAM-88120',
            'items' => [['product_id' => $phone->id, 'quantity' => 6, 'unit_cost' => 610, 'serials' => implode("\n", array_slice($serials, 0, 6)), 'batch_no' => 'SM-A15-2409'],
                ['product_id' => $phone->id, 'quantity' => 4, 'unit_cost' => 610, 'serials' => implode("\n", array_slice($serials, 6)), 'batch_no' => 'SM-A15-2411']]], $owner);
        $sales = app(SaleService::class);
        $customer = Party::where('establishment_id', $est->id)->where('name', 'محمد العتيبي')->first();
        $sales->create($register, ['party_id' => $customer?->id, 'items' => [['product_id' => $phone->id, 'quantity' => 1, 'serials' => [$serials[2]]]], 'payments' => [['method' => 'cash', 'amount' => 1000]]], $cashier);
        $sales->create($register, ['items' => [['product_id' => $phone->id, 'quantity' => 2, 'serials' => [$serials[0], $serials[5]]]], 'payments' => [['method' => 'cash', 'amount' => 2000]]], $cashier);
        $to = Location::where('branch_id', $register->branch_id)->where('id', '!=', $register->location_id)->first();
        if ($to) {
            app(StockTransferService::class)->transfer(['from_location_id' => $register->location_id, 'to_location_id' => $to->id, 'items' => [['product_id' => $phone->id, 'quantity' => 2]], 'notes' => 'جوالات للمستودع'], $owner);
        }
    }

    /** طقم: شاحن سريع + كيبل بسعر أقل من مجموعهما، وبيعة منه */
    private function seedBundles(Establishment $est, User $cashier): void
    {
        $charger = Product::where('establishment_id', $est->id)->where('name', 'شاحن سريع 25 واط')->first();
        $cable = Product::where('establishment_id', $est->id)->where('name', 'كيبل USB-C')->first();
        if (! $charger || ! $cable) {
            return;
        }
        $kit = Product::create([
            'establishment_id' => $est->id, 'category_id' => $charger->category_id, 'sku' => 'KIT-CHARGE', 'type' => 'bundle',
            'name' => 'طقم الشحن السريع (شاحن + كيبل)', 'price' => 95, 'unit' => 'طقم',
        ]);
        $kit->components()->sync([$charger->id => ['quantity' => 1], $cable->id => ['quantity' => 1]]);
        $kit->update(['cost' => $kit->load('components')->bundleCost()]);
        $kit->barcodes()->create(['establishment_id' => $est->id, 'barcode' => '6281000888001']);
        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        if ($register && $kit->bundleAvailable(DB::table('stock_levels')->where('location_id', $register->location_id)->pluck('quantity', 'product_id')) >= 1) {
            app(SaleService::class)->create($register, ['items' => [['product_id' => $kit->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 200]]], $cashier);
        }
    }

    /** المنتجات الرقمية (TAS-2775): بطاقة شحن برموز مستوردة، وترخيص يُولَّد، ودليل PDF للتحميل */
    private function seedDigital(Establishment $est, User $owner): void
    {
        \App\Support\Addons::enableFor($est, 'digital_goods');
        $cat = Category::firstOrCreate(['establishment_id' => $est->id, 'name' => 'منتجات رقمية']);
        $card = Product::create(['establishment_id' => $est->id, 'category_id' => $cat->id, 'sku' => 'DG-TOPUP50', 'type' => 'digital', 'digital_kind' => 'codes',
            'digital' => ['low_at' => 5, 'instructions' => 'افتح المتجر ← استرداد بطاقة، ثم أدخل الرمز.'], 'name' => 'بطاقة شحن متجر الألعاب 50 ريال', 'name_en' => 'Game store top-up card 50 SAR', 'price' => 50, 'cost' => 38, 'unit' => 'بطاقة']);
        app(DigitalGoods::class)->import($card, collect(range(1, 12))->map(fn ($i) => 'SBL-'.strtoupper(substr(md5('topup'.$i), 0, 4)).'-'.strtoupper(substr(md5('code'.$i), 0, 4)).'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))->join("\n"), 38, null, $owner);
        Product::create(['establishment_id' => $est->id, 'category_id' => $cat->id, 'sku' => 'DG-LIC', 'type' => 'digital', 'digital_kind' => 'license',
            'digital' => ['pattern' => 'SBL-XXXX-XXXX-9999', 'instructions' => 'فعّل البرنامج من الإعدادات ← الترخيص.'], 'name' => 'ترخيص برنامج المحاسبة (سنة)', 'name_en' => 'Accounting software license (1 year)', 'price' => 299, 'unit' => 'ترخيص']);
        $guide = Product::create(['establishment_id' => $est->id, 'category_id' => $cat->id, 'sku' => 'DG-GUIDE', 'type' => 'digital', 'digital_kind' => 'file',
            'digital' => ['max_downloads' => 3, 'link_days' => 7], 'name' => 'دليل التصوير بالجوال (PDF)', 'name_en' => 'Mobile photography guide (PDF)', 'price' => 39, 'unit' => 'ملف']);
        $path = 'digital/'.$est->id.'/'.$guide->id.'-sample.pdf';
        Storage::disk(DigitalGoods::DISK)->put($path, "%PDF-1.4\n% Lfeen sample guide\n");
        $guide->update(['digital' => $guide->digital + ['file' => $path, 'file_name' => 'mobile-photography-guide.pdf', 'file_size' => 2_480_000]]);
    }

    /** بطاقة هدية مستخدمة جزئيًا، بطاقة شركة بإصدار جماعي، وقسائم ترويجية */
    private function seedGiftCards(Establishment $est, User $owner, User $cashier): void
    {
        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        $product = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('track_batches', false)->where('track_serials', false)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register?->location_id)->where('quantity', '>=', 2)->pluck('product_id'))->first();
        if (! $register || ! $product) {
            return;
        }
        $service = app(GiftCardService::class);
        $gift = $service->sell($register, ['amount' => 500, 'method' => 'card', 'payment_terminal_id' => PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->value('id'), 'reference' => '418823',
            'recipient_name' => 'نورة القحطاني', 'recipient_phone' => '0551234567', 'message' => 'كل عام وأنتِ بخير'], $cashier)->first();
        // 120 من البطاقة والباقي نقدًا (النقد الزائد يرجع باقي)
        app(SaleService::class)->create($register, ['items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'gift_card', 'amount' => 120, 'gift_card' => $gift->code], ['method' => 'cash', 'amount' => max(50, (float) $product->price * 2)]]], $cashier);
        $company = Party::where('establishment_id', $est->id)->where('kind', 'company')->where('is_customer', true)->first();
        $service->sell($register, ['amount' => 200, 'quantity' => 4, 'method' => 'transfer', 'financial_account_id' => FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->value('id'),
            'reference' => 'TRX-55120', 'party_id' => $company?->id, 'message' => 'هدية الموظفين المتميزين'], $cashier);
        $service->issuePromo($est, null, ['amount' => 50, 'quantity' => 3, 'note' => 'حملة افتتاح الفرع', 'expires_on' => now(config('app.display_timezone'))->addDays(20)->toDateString()], $owner);
    }

    /** أوامر شغل: واحد قيد العمل بأجرة وقطعة أُضيفت أثناء العمل، وواحد فُوتر من الصندوق (الأمر سطر رئيسي وتحته بنوده) */
    private function seedWorkOrders(Establishment $est, User $owner, User $cashier): void
    {
        $register = CashRegister::whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        $parts = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->where('price', '>', 0)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register?->location_id)->where('quantity', '>=', 3)->pluck('product_id'))->take(2)->get();
        if (! $register || $parts->count() < 2) {
            return;
        }
        $labour = Product::create(['establishment_id' => $est->id, 'sku' => 'SRV-LAB', 'name' => 'أجرة الفحص والإصلاح', 'type' => 'service', 'price' => 0, 'cost' => 0, 'is_active' => true]);
        $wo = app(WorkOrderService::class);
        $line = fn ($p, $q = 1, $price = null) => ['product_id' => $p->id, 'quantity' => $q] + ($price ? ['price' => $price] : []);

        $a = $wo->create(['branch_id' => $register->branch_id, 'kind' => 'vehicle', 'customer_name' => 'سالم العتيبي', 'customer_phone' => '0551112233', 'item' => 'تويوتا كامري 2020', 'identifier' => 'أ ب ج 1234',
            'problem' => 'صوت عند الضغط على الفرامل، وتنبيه الزيت.', 'estimate' => 350, 'promised_on' => now(config('app.display_timezone'))->addDay()->toDateString(), 'technician_id' => $owner->id,
            'tasks' => [['type' => 'fault', 'text' => 'فحص نظام الفرامل'], ['type' => 'repair', 'text' => 'تغيير فحمات الأمام'], ['type' => 'maintenance', 'text' => 'تغيير الزيت والفلتر']],
            'items' => [$line($labour, 1, 180)]], $owner);
        $wo->setStatus($a, 'in_progress', $owner);
        $wo->update($a, ['items' => [$line($labour, 1, 180), $line($parts[0], 2)]], $owner);

        $b = $wo->create(['branch_id' => $register->branch_id, 'kind' => 'device', 'customer_name' => 'هند الشهري', 'customer_phone' => '0554445566', 'item' => 'سامسونج S23', 'identifier' => '356789104455221',
            'problem' => 'الجهاز لا يشحن.', 'estimate' => 120, 'technician_id' => $owner->id, 'tasks' => [['type' => 'repair', 'text' => 'تغيير منفذ الشحن']], 'items' => [$line($labour, 1, 90)]], $owner);
        $wo->setStatus($b, 'in_progress', $owner);
        $wo->update($b, ['report' => 'استُبدل منفذ الشحن، واختُبر الشحن السريع.', 'items' => [$line($labour, 1, 90), $line($parts[1], 1)]], $owner);
        $wo->setStatus($b, 'ready', $owner);
        $req = $wo->requestInvoice($b, $register->id, $owner);
        app(InvoiceRequestService::class)->accept($req, [['method' => 'cash', 'amount' => 100000]], $cashier);
    }

    /** متجر الفرع الرئيسي + طلبات بكل الحالات */
    private function seedOnlineStore(Establishment $est, User $cashier): void
    {
        $register = CashRegister::with('branch')->whereHas('openSession')->where('branch_id', $cashier->branchIds()->first())->first();
        if (! $register) {
            return;
        }
        $store = OnlineStore::create([
            'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'lfeen-'.strtolower($register->branch->code), 'name' => 'متجر '.$register->branch->name, 'tagline' => 'اطلب من الجوال واستلم من الفرع خلال 30 دقيقة',
            'notice' => 'نستقبل الطلبات يوميًا من 9 صباحًا إلى 11 مساءً — التوصيل داخل المدينة', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'delivery_fee' => 15, 'free_delivery_over' => 400, 'min_order' => 20, 'prep_minutes' => 30, 'phone' => '0500000000',
        ]);
        $zones = collect([
            ['name' => 'وسط الرياض', 'areas' => 'العليا، السليمانية، الملز، المربع', 'fee' => 10, 'eta_minutes' => 30],
            ['name' => 'شمال الرياض', 'areas' => 'النرجس، الياسمين، الملقا، حطين، العارض', 'fee' => 20, 'min_order' => 60, 'eta_minutes' => 45],
            ['name' => 'شرق الرياض', 'areas' => 'الروضة، النسيم، الريان، القدس', 'fee' => 20, 'min_order' => 60, 'eta_minutes' => 50],
            ['name' => 'جنوب وغرب الرياض', 'areas' => 'الشفا، العزيزية، السويدي، ظهرة لبن', 'fee' => 30, 'min_order' => 100, 'free_over' => 600, 'eta_minutes' => 70],
        ])->map(fn ($z, $i) => $store->zones()->create($z + ['sort' => $i]));
        $store->zones()->create(['name' => 'الدرعية', 'areas' => 'متوقفة مؤقتًا', 'fee' => 40, 'min_order' => 150, 'eta_minutes' => 90, 'is_active' => false, 'sort' => 9]);
        $ids = OnlineOrderService::catalogQuery($store)->where('type', 'stock')->where('track_serials', false)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $store->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->take(6)->pluck('id');
        if ($ids->count() < 6) {
            return;
        }
        // تصميم الرئيسية: شريط إعلان، وأصناف مميزة، ومواصفات لأول صنفين
        $store->update(['design' => [
            'sections' => collect(array_keys(OnlineStore::SECTIONS))->map(fn ($k) => ['key' => $k, 'on' => true, 'title' => null])->all(),
            'announcement' => ['text' => 'توصيل مجاني للطلبات فوق 400 ريال داخل الرياض', 'link' => null],
            'featured' => $ids->take(4)->all(),
        ]]);
        Product::whereIn('id', $ids->take(2))->each(fn (Product $p) => $p->update(['specs' => [['label' => 'بلد الصنع', 'value' => 'المملكة العربية السعودية'], ['label' => 'التغليف', 'value' => 'عبوة محكمة الإغلاق']]]));
        $svc = app(OnlineOrderService::class);
        $place = fn (string $name, string $phone, string $how, array $lines, array $more = []) => $svc->place($store, ['name' => $name, 'phone' => $phone, 'fulfilment' => $how,
            'items' => array_map(fn ($l) => ['product_id' => $ids[$l[0]], 'quantity' => $l[1]], $lines)] + $more);
        $address = ['address' => 'حي النرجس، شارع الأمير محمد بن سعد، مبنى 12 — بجوار مسجد الرحمن', 'zone_id' => $zones[1]->id, 'lat' => 24.8295391, 'lng' => 46.6408732];

        $done = $place('سارة العتيبي', '0551112233', 'pickup', [[0, 2], [1, 1]]);
        $svc->accept($done, $cashier);
        $svc->ready($done, $cashier);
        $svc->invoice($done, $register, [['method' => 'card', 'amount' => (float) $done->total, 'payment_terminal_id' => PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->value('id')]], $cashier);

        $ready = $place('فهد الدوسري', '0564445566', 'pickup', [[2, 1], [3, 2]], ['notes' => 'بمر بعد العصر']);
        $svc->ready($ready, $cashier);
        $svc->accept($place('ريم الشهري', '0539998877', 'delivery', [[4, 3], [0, 1]], $address), $cashier);
        // المندوب: طلب في الطريق، وطلبين سلّمهم نقدًا (واحد في عهدته وواحد سلّمه للصندوق)، وواحد بالشبكة
        $driver = User::where('email', 'driver@lfeen.test')->first();
        $center = ['address' => 'حي الملز، شارع الجامعة، عمارة 4 — الدور الثاني', 'zone_id' => $zones[0]->id];
        $out = fn ($o) => $svc->dispatch($svc->accept($o, $cashier), $cashier, $driver->id);
        $out($place('نواف القحطاني', '0583332211', 'delivery', [[2, 1], [5, 1]], $center));
        $settled = $out($place('لمى العنزي', '0598887766', 'delivery', [[0, 2]], $center));
        $svc->deliver($settled, $driver, 'cash');
        $svc->settle($driver, $register, [$settled->id], $cashier);
        $svc->deliver($out($place('سعود الحربي', '0571119988', 'delivery', [[1, 2]], $center + ['notes' => 'الباب الخلفي'])), $driver, 'cash');
        $terminal = PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->value('id');
        $svc->deliver($out($place('أمل الزهراني', '0562224433', 'delivery', [[3, 1]], $center)), $driver, 'card', $terminal);
        // أزمنة واقعية للديمو: خرج قبل التسليم بـ 20–50 دقيقة (واحد متأخر عن مدة المنطقة)
        foreach (OnlineOrder::whereNotNull('delivered_at')->orderBy('id')->get() as $i => $o) {
            $o->update(['out_at' => $o->delivered_at->copy()->subMinutes([22, 41, 27][$i % 3]), 'assigned_at' => $o->delivered_at->copy()->subMinutes([35, 55, 40][$i % 3])]);
        }
        $place('عبدالله المطيري', '0547771122', 'delivery', [[5, 2]], $address + ['notes' => 'اتصل قبل الوصول']);
        $place('خالد الغامدي', '0501234987', 'pickup', [[1, 1], [2, 1], [3, 1]]);
        $svc->cancel($place('منى الحربي', '0596665544', 'pickup', [[3, 1]]), 'طلبت بالغلط');
        // صفحة المنتج (TAS-2786): وصف منسّق، وخيارات التغليف (اختيار واحد) وخدمات إضافية (متعدد، منها المجاني)، والملاحظة والإهداء، وطلب هدية بها
        $gift = Product::find($ids[0]);
        $gift->update(['store_note' => true, 'store_gift' => true, 'description' => trim($gift->description ?? '') !== '' ? $gift->description : "منتج **مختار بعناية** من أفضل المصادر، يصلك بحالة ممتازة ومغلفًا بإحكام.\n\n# المميزات\n- جودة عالية تدوم\n- مناسب للاستخدام اليومي وللإهداء\n- يُحفظ في مكان جاف بعيدًا عن الشمس\n\nللاستفسار عن الكميات الكبيرة تواصل معنا عبر واتساب."]);
        $wrap = ModifierGroup::create(['establishment_id' => $est->id, 'name' => 'التغليف', 'name_en' => 'Wrapping', 'min_select' => 0, 'max_select' => 1, 'sort' => 20]);
        $wrap->options()->createMany([['name' => 'تغليف هدية', 'name_en' => 'Gift wrap', 'price' => 10, 'sort' => 1], ['name' => 'تغليف فاخر بصندوق', 'name_en' => 'Luxury box', 'price' => 25, 'sort' => 2]]);
        $more = ModifierGroup::create(['establishment_id' => $est->id, 'name' => 'خدمات إضافية', 'name_en' => 'Add-on services', 'min_select' => 0, 'max_select' => 2, 'sort' => 21]);
        $more->options()->createMany([['name' => 'بطاقة إهداء مكتوبة', 'name_en' => 'Written gift card', 'price' => 5, 'sort' => 1], ['name' => 'شريطة ملونة', 'name_en' => 'Coloured ribbon', 'price' => 0, 'sort' => 2], ['name' => 'باقة ورد صغيرة', 'name_en' => 'Small bouquet', 'price' => 35, 'sort' => 3]]);
        $gift->modifierGroups()->sync([$wrap->id, $more->id]);
        $svc->place($store, ['name' => 'هيا السبيعي', 'phone' => '0552227788', 'fulfilment' => 'pickup', 'items' => [['product_id' => $gift->id, 'quantity' => 1,
            'modifiers' => [$wrap->options[1]->id, $more->options[0]->id, $more->options[1]->id], 'note' => 'اكتبوا على البطاقة: مبروك التخرج']],
            'gift' => ['name' => 'نورة', 'phone' => '0558889900', 'message' => 'مبروك التخرج يا نورة، فخورون بك', 'hide_price' => true]]);
        // السلة المتروكة (TAS-2754): متروكتان (إحداهما ذُكّرت بواتساب)، ومستعادة بطلب، ونشطة الآن
        $store->update(['addons' => [...Addons::STORE_DEFAULT, StoreCarts::ADDON], 'cart_recovery' => ['delay' => 60, 'auto' => 1, 'second' => 24, 'code' => null]]);
        $cust = fn (string $name, string $phone) => Party::firstOrCreate(['establishment_id' => $est->id, 'phone' => $phone, 'is_customer' => true], ['kind' => 'individual', 'name' => $name, 'code' => 'C-'.substr($phone, -5)]);
        $cart = function (Party $p, array $lines, int $hoursAgo, array $more = []) use ($store, $ids) {
            $c = StoreCarts::sync($store, $p, array_map(fn ($l) => ['product_id' => $ids[$l[0]], 'quantity' => $l[1]], $lines));
            $at = now()->subHours($hoursAgo);
            $c->forceFill(['last_activity_at' => $at, 'created_at' => $at] + $more)->save();

            return $c;
        };
        $cart($cust('ريم القحطاني', '0553334411'), [[0, 1], [2, 2]], 5, ['abandoned_at' => now()->subHours(4)]);
        $cart($cust('فهد الدوسري', '0507778822'), [[1, 3]], 30, ['abandoned_at' => now()->subHours(29), 'reminders' => 1, 'last_reminded_at' => now()->subHours(26), 'last_reminder_via' => 'whatsapp']);
        $back = $cust('لمى الشهري', '0564449911');
        $c = $cart($back, [[3, 2]], 50, ['abandoned_at' => now()->subHours(49), 'reminders' => 1, 'last_reminded_at' => now()->subHours(48), 'last_reminder_via' => 'sms', 'restored_at' => now()->subHours(30)]);
        $o = $svc->place($store, ['name' => $back->name, 'phone' => $back->phone, 'fulfilment' => 'pickup', 'items' => [['product_id' => $ids[3], 'quantity' => 2]]], $back);
        $c->update(['online_order_id' => $o->id, 'recovered_at' => now()->subHours(30), 'recovered_total' => $o->total]);
        $cart($cust('عبدالله المالكي', '0598881133'), [[4, 1]], 0);
        // تحصيل المندوب من شركة الأفق (نقد في عهدته لين يسلّمه للكاشير)
        if ($company = Party::where('establishment_id', $est->id)->where('balance', '>', 300)->where('kind', 'company')->orderBy('id')->first()) {
            $col = app(CustomerCollection::class);
            // أمس: 200 نقد تسلّمت للصندوق + 150 شبكة، واليوم 300 نقد لسه في عهدته (لـ«تحصيلاتي» وتقرير المحصّلين)
            $old = $col->collect($company, $driver, ['method' => 'cash', 'amount' => 200, 'note' => 'دفعة أكتوبر']);
            $card = $col->collect($company, $driver, ['method' => 'card', 'amount' => 150, 'payment_terminal_id' => $terminal]);
            CashMovement::whereKey([$old->id, $card->id])->update(['created_at' => now()->subDay()->setTime(11, 30)]);
            $svc->settle($driver, $register, [], $cashier, [$old->id]);
            $col->collect($company, $driver, ['method' => 'cash', 'amount' => 300, 'note' => 'دفعة من المتأخرات']);
        }
        // سندات من المكتب: قبض بتحويل بنكي، صرف لمورد، وسند مكرر ملغي (لشاشة «سندات القبض والصرف»)
        $vouchers = app(PartyVoucherService::class);
        $bank = FinancialAccount::where('establishment_id', $est->id)->where('type', 'bank')->value('id');
        if ($company && $bank && (float) $company->fresh()->balance > 400) {
            $vouchers->create($company, $register, 'in', ['method' => 'transfer', 'amount' => 400, 'financial_account_id' => $bank, 'reference' => 'SARIE-88231'], $cashier, 'سداد فواتير سبتمبر');
            $dup = $vouchers->create($company, $register, 'in', ['method' => 'transfer', 'amount' => 400, 'financial_account_id' => $bank, 'reference' => 'SARIE-88231'], $cashier, 'سداد فواتير سبتمبر');
            $vouchers->cancel($dup, $cashier, 'تسجيل مكرر لنفس التحويل');
        }
        if ($supplier = Party::where('establishment_id', $est->id)->where('is_supplier', true)->where('balance', '<', -500)->orderBy('id')->first()) {
            $vouchers->create($supplier, $register, 'out', ['method' => $bank ? 'transfer' : 'cash', 'amount' => 500, 'financial_account_id' => $bank, 'reference' => $bank ? 'TRF-5521' : null], $cashier, 'دفعة على الحساب');
        }
        // الشيكات (لشاشة «الشيكات»): مستلمة جا تاريخها وقادمة ومحصّلة ومرتدة، وصادرة للمورد تستحق قريب ومصروفة
        if ($bank) {
            $owner = User::where('establishment_id', $est->id)->where('email', 'admin@lfeen.test')->first() ?? $cashier;
            $cheques = app(ChequeService::class);
            $chq = function (Party $party, string $dir, float $amount, string $number, string $bankName, int $dueIn, int $agoDays) use ($vouchers, $register, $cashier) {
                $v = $vouchers->create($party, $register, $dir, ['method' => 'cheque', 'amount' => $amount, 'cheque_number' => $number, 'cheque_bank' => $bankName,
                    'due_date' => now()->addDays($dueIn)->toDateString()], $cashier, $dir === 'in' ? 'سداد بشيك مؤجل' : 'دفعة بشيك');
                $v->forceFill(['created_at' => now()->subDays($agoDays)->setTime(10, 15)])->save();

                return $v->cheque;
            };
            // المبالغ نسبة من رصيد العميل عشان يبقى عليه مستحق بعد الشيكات
            $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('kind', 'company')->where('balance', '>', 1000)->orderByDesc('balance')->get();
            $c1 = $customers->first();
            $c2 = $customers->get(1) ?? $c1;
            if ($c1) {
                $chq($c1, 'in', round($c1->balance * 0.3, -1), '004518', 'البنك الأهلي السعودي', -1, 2);
                $chq($c2, 'in', round($c2->balance * 0.35, -1), '117302', 'مصرف الراجحي', 6, 1);
                $chq($c1, 'in', round($c1->balance * 0.2, -1), '220145', 'بنك الرياض', 25, 0);
                $cheques->collect($chq($c2, 'in', round($c2->balance * 0.25, -1), '090877', 'مصرف الإنماء', -3, 3), $bank, now()->subDay()->toDateString(), $owner);
                $cheques->bounce($chq($c1, 'in', round($c1->balance * 0.15, -1), '004402', 'البنك الأهلي السعودي', -2, 2), 'عدم كفاية الرصيد', $owner);
            }
            // دفتر شيكات للبنك: الصادر الجديد ياخذ الورقة التالية
            ChequeBook::create(['establishment_id' => $est->id, 'financial_account_id' => $bank, 'first_number' => 500041, 'last_number' => 500065, 'next_number' => 500041,
                'digits' => 6, 'notes' => 'دفتر 25 ورقة', 'created_by' => $owner->id]);
            if ($supplier) {
                $chq($supplier, 'out', 4200, '500031', 'مصرف الراجحي', 2, 1);
                $cheques->collect($chq($supplier, 'out', 2600, '500027', 'مصرف الراجحي', -1, 3), $bank, now()->subDay()->toDateString(), $owner);
            }
            // شيكات ميدانية: واحد تسلّمت ورقته للمكتب، وواحد لسه مع المندوب من أمس (تنبيه «أوراق شيكات مع المحصّلين»)
            if ($company && (float) ($left = $company->fresh()->balance) > 300) {
                $col = app(CustomerCollection::class);
                $given = $col->collect($company, $driver, ['method' => 'cheque', 'amount' => round($left * 0.3, -1), 'cheque_number' => '316604', 'cheque_bank' => 'بنك البلاد', 'due_date' => now()->addDays(10)->toDateString()]);
                $held = $col->collect($company, $driver, ['method' => 'cheque', 'amount' => round($left * 0.25, -1), 'cheque_number' => '316611', 'cheque_bank' => 'بنك البلاد', 'due_date' => now()->addDays(20)->toDateString()]);
                CashMovement::whereKey($given->id)->update(['created_at' => now()->subDays(2)->setTime(12, 10)]);
                CashMovement::whereKey($held->id)->update(['created_at' => now()->subDay()->setTime(9, 40)]);
                $held->cheque->forceFill(['created_at' => now()->subDay()->setTime(9, 40)])->save();
                app(ChequeService::class)->receive([$given->cheque], $cashier);
            }
        }
    }

    private function seedParties(Establishment $est): void
    {
        $parties = [
            ['individual', 'C-0001', 'عميل نقدي', null, true, false],
            ['individual', 'C-0002', 'محمد العتيبي', null, true, false],
            ['company', 'C-0003', 'شركة الأفق للمقاولات', '310000000000003', true, false],
            ['company', 'S-0001', 'مؤسسة التوريدات الحديثة', '311111111100003', false, true],
        ];
        foreach ($parties as [$kind, $code, $name, $vat, $customer, $supplier]) {
            Party::create([
                'establishment_id' => $est->id, 'kind' => $kind, 'code' => $code, 'name' => $name,
                'vat_number' => $vat, 'is_customer' => $customer, 'is_supplier' => $supplier,
                'phone' => '05'.rand(10000000, 99999999),
            ]);
        }

        // عناوين التوصيل للعملاء وفروع المورد
        $p = fn ($code) => Party::where('establishment_id', $est->id)->where('code', $code)->first();
        $svc = app(PartyAddressService::class);
        $p('C-0003')->update(['cr_number' => '1010334455', 'address' => ['city' => 'الرياض', 'district' => 'الصحافة', 'street' => 'طريق العليا', 'building' => '7421', 'postal_code' => '13315']]);
        $svc->save($p('C-0002'), 'address', ['label' => 'البيت', 'city' => 'الرياض', 'district' => 'النرجس', 'street' => 'شارع الأمير محمد', 'details' => 'فيلا 12، البوابة الشرقية']);
        $svc->save($p('C-0002'), 'address', ['label' => 'العمل', 'city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد', 'building' => '2322', 'contact_name' => 'الاستقبال', 'phone' => '0551112233']);
        $svc->save($p('C-0003'), 'address', ['label' => 'المكتب الرئيسي', 'city' => 'الرياض', 'district' => 'الصحافة', 'street' => 'طريق العليا', 'building' => '7421', 'postal_code' => '13315']);
        $svc->save($p('C-0003'), 'address', ['label' => 'موقع مشروع الملقا', 'city' => 'الرياض', 'district' => 'الملقا', 'details' => 'بجانب مسجد الملقا الكبير', 'contact_name' => 'م. فهد', 'phone' => '0553334444']);
        $sup = $p('S-0001');
        $sup->update(['iban' => 'SA0380000000608010167519', 'payment_terms_days' => 30, 'cr_number' => '1010998877']);
        $svc->save($sup, 'branch', ['label' => 'الفرع الرئيسي — الرياض', 'city' => 'الرياض', 'district' => 'السلي', 'street' => 'طريق الخرج', 'contact_name' => 'خالد المطيري', 'phone' => '0501234567']);
        $svc->save($sup, 'branch', ['label' => 'فرع جدة', 'city' => 'جدة', 'district' => 'الصناعية', 'contact_name' => 'سامي الغامدي', 'phone' => '0559876500']);
        $svc->save($sup, 'branch', ['label' => 'مستودع الدمام', 'city' => 'الدمام', 'district' => 'الثانية الصناعية', 'details' => 'الاستلام 7ص–3م']);
    }

    /** وردية مفتوحة على الصندوق الأول مع حركات داخل/طالع لعرض الصندوق */
    private function seedTodayMovements(Establishment $est, User $owner): void
    {
        $register = CashRegister::with('terminals', 'branch')->first();
        $session = RegisterSession::create([
            'cash_register_id' => $register->id, 'opened_by' => $owner->id,
            'opened_at' => now()->startOfDay()->addHours(9), 'opening_cash' => 500,
        ]);
        $terminal = $register->terminals->first();

        $rows = [
            ['in', 'cash', 320, 'sale', null, 'مبيعات نقدية'],
            ['in', 'card', 845.5, 'sale', $terminal, 'مبيعات شبكة'],
            ['in', 'transfer', 1200, 'sale', null, 'تحويل من شركة الأفق'],
            ['out', 'cash', 75, 'expense', null, 'مصروف ضيافة'],
        ];
        foreach ($rows as [$direction, $method, $amount, $category, $term, $description]) {
            CashMovement::create([
                'establishment_id' => $est->id, 'branch_id' => $register->branch_id,
                'cash_register_id' => $register->id, 'register_session_id' => $session->id,
                'direction' => $direction, 'method' => $method, 'amount' => $amount, 'category' => $category,
                'financial_account_id' => match ($method) {
                    'cash' => $register->cash_account_id,
                    'card' => $term->settlement_account_id,
                    default => FinancialAccount::where('type', 'bank')->value('id'),
                },
                'payment_terminal_id' => $term?->id,
                'description' => $description, 'user_id' => $owner->id,
            ]);
        }
    }

    /** زيارات المتجر لآخر 60 يومًا (TAS-2885) لتظهر لوحة المتجر ببيانات معقولة: المصادر والأجهزة والساعات والقمع والبحث */
    private function seedStoreStats(Establishment $est): void
    {
        $store = OnlineStore::where('establishment_id', $est->id)->orderBy('id')->first();
        if (! $store || app()->runningUnitTests()) {
            return;
        }
        mt_srand(2885);
        $products = OnlineOrderService::catalogQuery($store)->orderBy('id')->limit(12)->pluck('public_id')->all();
        $pick = fn (array $weights) => (function () use ($weights) {
            $r = mt_rand(1, array_sum($weights));
            foreach ($weights as $k => $w) {
                if (($r -= $w) <= 0) {
                    return (string) $k;
                }
            }
        })();
        $rows = [];
        for ($d = 59; $d >= 0; $d--) {
            $day = now()->subDays($d)->toDateString();
            $weekend = in_array(now()->subDays($d)->dayOfWeek, [4, 5], true); // الخميس والجمعة أعلى
            $sessions = (int) round(mt_rand(70, 130) * ($weekend ? 1.4 : 1) * (1 + (59 - $d) / 120));
            $tally = [];
            $add = function (string $m, string $k = '', int $n = 1) use (&$tally) {
                $tally[$m."\0".$k] = ($tally[$m."\0".$k] ?? 0) + $n;
            };
            for ($i = 0; $i < $sessions; $i++) {
                $add('sessions');
                $add('source', $src = $pick(['direct' => 38, 'social' => 30, 'search' => 18, 'campaign' => 10, 'referral' => 4]));
                $src === 'social' && $add('referrer', $pick(['instagram.com' => 5, 'snapchat.com' => 4, 'x.com' => 2, 'tiktok.com' => 3]));
                $src === 'search' && $add('referrer', 'google.com');
                $add('device', $pick(['mobile' => 78, 'desktop' => 17, 'tablet' => 5]));
                $add('hour', $pick([9 => 2, 10 => 3, 11 => 3, 12 => 4, 13 => 5, 14 => 3, 15 => 3, 16 => 4, 17 => 5, 18 => 6, 19 => 7, 20 => 9, 21 => 10, 22 => 8, 23 => 4, 0 => 2]));
                $pages = mt_rand(1, 6);
                $add('visits', '', $pages);
                if ($products && mt_rand(1, 100) <= 64) {
                    $add('funnel_product');
                    $add('pview', $products[min(count($products) - 1, (int) floor(count($products) * (mt_rand(0, 100) / 100) ** 2))], max(1, $pages - 1));
                    if (mt_rand(1, 100) <= 34) {
                        $add('funnel_cart');
                        if (mt_rand(1, 100) <= 55) {
                            $add('funnel_checkout');
                            mt_rand(1, 100) <= 58 && $add('funnel_order');
                        }
                    }
                }
                if (mt_rand(1, 100) <= 12) {
                    $q = $pick(['قهوة' => 9, 'شاحن' => 7, 'سماعة' => 6, 'تمر' => 5, 'حليب' => 4, 'كيبل' => 3, 'ماء قلوي' => 2, 'كيك' => 2, 'قهوة مختصة مطحونة' => 1]);
                    $add('search', $q);
                    in_array($q, ['ماء قلوي', 'كيك', 'قهوة مختصة مطحونة'], true) && $add('search_none', $q);
                }
            }
            $visitors = (int) round($sessions * 0.82);
            $add('visitors', 'new', (int) round($visitors * 0.63));
            $add('visitors', 'returning', $visitors - (int) round($visitors * 0.63));
            foreach ($tally as $key => $n) {
                [$m, $k] = explode("\0", $key);
                $rows[] = ['online_store_id' => $store->id, 'day' => $day, 'metric' => $m, 'dim' => $k, 'hits' => $n];
            }
        }
        collect($rows)->chunk(500)->each(fn ($c) => DB::table('store_stats')->insert($c->all()));
    }

    /**
     * تطبيقات التوصيل (TAS-3065) في مطعم التجربة: هنقرستيشن وجاهز وكيتا عن طريق Deliverect ونينجا بالربط المباشر (حسابات تجربة لا تتصل بالمنصات)،
     * وطلبات بكل الحالات: جديد، وجديد بصنف غير مربوط، وقيد التحضير في المطبخ، وجاهز، ومستلمة بفواتيرها على حسابات المستحقات.
     */
    /** صالة المطعم التجريبي (TAS-3616): الجلسات الخارجية في الأرضي، وطابق أول فيه قسم للعائلات وآخر للأفراد */
    private function seedDiningLayout(Branch $branch): void
    {
        $hall = DiningLayout::ensure($branch);
        $hall->update(['name_en' => 'Main hall']);
        $hall->floor->update(['name_en' => 'Ground floor']);
        $section = fn ($floor, $name, $en, $kind, $sort) => DiningSection::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id,
            'dining_floor_id' => $floor->id, 'name' => $name, 'name_en' => $en, 'kind' => $kind, 'sort' => $sort]);
        $outdoor = $section($hall->floor, 'الجلسات الخارجية', 'Outdoor', 'mixed', 2);
        DiningLayout::bulk($outdoor, 'O', 1, 4, ['min_seats' => 2, 'seats' => 4, 'shape' => 'round']);
        $first = DiningFloor::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'name' => 'الطابق الأول', 'name_en' => 'First floor', 'sort' => 2]);
        DiningLayout::bulk($section($first, 'قسم العائلات', 'Family section', 'families', 1), 'F', 1, 6, ['min_seats' => 3, 'seats' => 8, 'shape' => 'booth']);
        DiningLayout::bulk($section($first, 'قسم الأفراد', 'Individuals', 'individuals', 2), 'S', 1, 4, ['min_seats' => 1, 'seats' => 2, 'shape' => 'square']);
    }

    private function seedDeliveryApps(User $owner, CashRegister $register, array $ids): void
    {
        $apps = app(DeliveryApps::class);
        if (! $register->openSession) {
            app(RegisterSessionService::class)->open($register, 0, $owner);
            $register->load('openSession');
        }
        $channels = [];
        foreach ([['hungerstation', 'deliverect', 'CL-HS-0412', 20, false], ['jahez', 'deliverect', 'CL-JZ-0412', 18, false], ['keeta', 'deliverect', 'CL-KT-0412', 15, false], ['ninja', 'direct', 'NJ-7781', 17, true]] as [$platform, $connector, $ref, $rate, $auto]) {
            $account = FinancialAccount::create(['establishment_id' => $owner->establishment_id, 'type' => 'delivery', 'name' => 'مستحقات '.DeliveryChannel::PLATFORMS[$platform], 'is_active' => true]);
            $channels[$platform] = DeliveryChannel::create([
                'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'platform' => $platform, 'connector' => $connector, 'store_ref' => $ref,
                'credentials' => ['demo' => true] + ($connector === 'direct' ? ['secret' => Str::random(40)] : ['client_id' => 'demo-client', 'account_id' => 'demo-account', 'location_id' => 'demo-location', 'sandbox' => true]),
                'financial_account_id' => $account->id, 'commission_rate' => $rate, 'prep_minutes' => 20, 'auto_accept' => $auto, 'last_order_at' => now(),
            ]);
        }
        $n = 0;
        $order = function (string $platform, string $display, string $customer, array $lines, string $state, int $ago, float $discount = 0) use ($apps, $channels, $owner, $register, &$n) {
            $c = $channels[$platform];
            $items = $apps->map($c, array_map(fn ($l) => ['external_id' => $l[0], 'name' => $l[1], 'quantity' => (float) $l[2], 'price' => (float) $l[3], 'remark' => $l[4] ?? null], $lines));
            $subtotal = array_sum(array_map(fn ($l) => $l[2] * $l[3], $lines));
            $o = DeliveryOrder::create([
                'establishment_id' => $c->establishment_id, 'branch_id' => $c->branch_id, 'delivery_channel_id' => $c->id, 'platform' => $platform,
                'external_id' => 'demo-'.(++$n), 'display_id' => $display, 'customer_name' => $customer, 'address' => 'حي الملقا، الرياض', 'items' => $items,
                'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'paid' => true,
            ]);
            $o->forceFill(['created_at' => now()->subMinutes($ago), 'updated_at' => now()->subMinutes($ago)])->save();
            if ($state !== 'new') {
                $apps->accept($o, $owner, 20);
            }
            if ($state === 'ready') {
                $apps->ready($o->fresh(), $owner);
            }
            if ($state === 'completed') {
                $apps->complete($o->fresh(), $owner, $register);
            }
            // أوقات واقعية: القبول بعد دقيقتين، والتحضير 14 إلى 22 دقيقة
            if ($state !== 'new') {
                $at = $o->created_at;
                $o->refresh()->forceFill(['accepted_at' => $at->copy()->addMinutes(2), 'pickup_at' => $at->copy()->addMinutes(22)] + (in_array($state, ['ready', 'completed'], true)
                    ? ['ready_at' => $at->copy()->addMinutes(14 + $n * 2)] : []) + ($state === 'completed' ? ['completed_at' => $at->copy()->addMinutes(25 + $n * 2)] : []))->save();
            }
        };
        $order('hungerstation', 'H-4821', 'ريم', [['5003', 'مندي لحم', 1, 65], ['5014', 'Fresh orange juice', 2, 12]], 'completed', 140, 6.5);
        $order('jahez', '77310', 'عبدالله', [['5005', 'شاورما عربي', 3, 22], ['5006', 'بطاطس مقلية', 2, 9]], 'completed', 110);
        $order('keeta', 'K9A2', 'سارة', [['5001', 'برجر لحم', 2, 34, 'جبن شيدر'], ['5011', 'قهوة عربية', 1, 8]], 'completed', 95);
        $order('ninja', '30551', 'فيصل', [['5004', 'كبسة دجاج', 2, 40]], 'completed', 80);
        $order('keeta', 'K9F7', 'منيرة', [['5004', 'كبسة دجاج', 1, 40], ['5007', 'حمص', 1, 12]], 'accepted', 12);
        $order('ninja', '30618', 'تركي', [['5002', 'برجر دجاج', 2, 30, 'بدون بصل'], ['5006', 'بطاطس مقلية', 1, 9]], 'ready', 18);
        $order('hungerstation', 'H-4907', 'نورة', [['5001', 'برجر لحم', 2, 34], ['5006', 'بطاطس مقلية', 2, 9]], 'new', 2);
        $order('jahez', '77402', 'خالد', [['JZ-FAM-4', 'وجبة عائلية (4 أشخاص)', 1, 129], ['5008', 'سلطة فتوش', 1, 15]], 'new', 1);
    }

    /** بطاقات الخصم (TAS-2984): الفئات الجاهزة، وخطتان، وشركاء بفروع في الرياض وجدة ومزايا متنوعة، وبطاقات واستخدامات */
    private function seedDiscountCards(Establishment $est, User $owner): void
    {
        $svc = app(DiscountCards::class);
        $svc->starter($est);
        $cat = fn (string $name) => DiscountCategory::where('establishment_id', $est->id)->where('name', $name)->value('id');
        $plans = collect([['فردية', 'Single', 12, 199, 1], ['عائلية', 'Family', 12, 449, 4]])->map(function ($p, $i) use ($est, $svc) {
            $plan = DiscountPlan::create(['establishment_id' => $est->id, 'name' => $p[0], 'name_en' => $p[1], 'months' => $p[2], 'price' => $p[3], 'members' => $p[4], 'sort' => $i]);
            $svc->syncProduct($plan);

            return $plan;
        });
        $partners = [
            ['عيادات الابتسامة لطب الأسنان', 'Smile Dental Clinics', 'الأسنان', 'حتى 30%', 'تنظيف وتبييض وتقويم بأحدث التقنيات، وأطباء استشاريون.', [['العليا', 'الرياض', 'العليا', 24.6909, 46.6855], ['التحلية', 'جدة', 'الأندلس', 21.5433, 39.1586]],
                [['خصم 20% على الكشف والعلاج', 'percent', 20, 'all', null, null, 300], ['تنظيف الأسنان بسعر خاص', 'offer', 0, 'item', 'تنظيف الأسنان', 350, null]]],
            ['بصريات الرؤية', 'Vision Optics', 'البصريات', '25%', 'نظارات طبية وشمسية وعدسات لاصقة، وفحص نظر مجاني.', [['الملقا', 'الرياض', 'الملقا', 24.8106, 46.6236]],
                [['خصم 25% على النظارات الطبية', 'percent', 25, 'category', 'النظارات الطبية', null, null], ['فحص النظر مجانًا', 'offer', 0, 'item', 'فحص النظر', 100, null]]],
            ['صيدلية الشفاء', 'Al Shifa Pharmacy', 'الصيدليات', '10%', 'أدوية ومستلزمات طبية ومنتجات عناية.', [['النرجس', 'الرياض', 'النرجس', 24.8402, 46.6738], ['الصفا', 'جدة', 'الصفا', 21.5869, 39.2163]],
                [['خصم 10% على منتجات العناية', 'percent', 10, 'category', 'منتجات العناية', null, 100]]],
            ['مطعم بيت المندي', 'Mandi House', 'المطاعم والمقاهي', '15%', 'مندي ومظبي ومشويات على الطريقة اليمنية.', [['الياسمين', 'الرياض', 'الياسمين', 24.8233, 46.6464]],
                [['خصم 15% على الفاتورة', 'percent', 15, 'all', null, null, 75]]],
            ['مركز النخبة للياقة', 'Elite Fitness', 'اللياقة والرياضة', '50 ر.س', 'نادٍ رياضي بأجهزة حديثة ومدربين معتمدين.', [['الصحافة', 'الرياض', 'الصحافة', 24.8045, 46.6378]],
                [['خصم 50 ر.س على الاشتراك الشهري', 'amount', 50, 'item', 'الاشتراك الشهري', 300, null]]],
            ['مغسلة اللمعة للسيارات', 'Shine Car Wash', 'السيارات', '20%', 'غسيل وتلميع وحماية للسيارات.', [['الروضة', 'جدة', 'الروضة', 21.5612, 39.1592]],
                [['خصم 20% على التلميع', 'percent', 20, 'category', 'التلميع', null, null]]],
        ];
        $made = [];
        foreach ($partners as $i => [$name, $en, $category, $headline, $about, $branches, $benefits]) {
            $p = DiscountPartner::create(['establishment_id' => $est->id, 'discount_category_id' => $cat($category), 'name' => $name, 'name_en' => $en,
                'slug' => DiscountCards::slug($est->id, $en), 'headline' => $headline, 'description' => $about, 'phone' => '05'.str_pad((string) (50000000 + $i * 1111111), 8, '0', STR_PAD_LEFT),
                'is_featured' => $i < 2, 'sort' => $i]);
            foreach ($branches as [$bn, $city, $district, $lat, $lng]) {
                $p->branches()->create(['name' => 'فرع '.$bn, 'city' => $city, 'district' => $district, 'lat' => $lat, 'lng' => $lng, 'hours' => 'يوميًا 9 ص – 11 م']);
            }
            foreach ($benefits as $j => [$title, $type, $value, $scope, $text, $orig, $max]) {
                $p->benefits()->create(['title' => $title, 'type' => $type, 'value' => $value, 'scope' => $scope, 'scope_text' => $text, 'original_price' => $orig, 'max_discount' => $max,
                    'limit_count' => $type === 'offer' ? 1 : null, 'limit_period' => $type === 'offer' ? 'year' : null, 'sort' => $j]);
            }
            $made[] = $p->load('benefits', 'branches');
        }
        $parties = Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('id')->limit(4)->get();
        foreach ($parties as $k => $party) {
            $cards = $svc->issue($plans[$k === 0 ? 1 : 0], 1, ['party_id' => $party->id, 'starts_on' => now()->subMonths(3 - $k)->toDateString()], $owner);
            foreach ($made as $m => $p) {
                if (($m + $k) % 2 === 0 && ($b = $p->benefits->firstWhere('type', '!=', 'offer'))) {
                    $svc->record($p, $cards->first(), ['benefit' => $b->public_id, 'bill' => 150 + 40 * $m, 'branch' => $p->branches->first()?->public_id, 'reference' => 'B-'.(1000 + $m * 10 + $k)]);
                }
            }
        }
    }

    private function brief(): bool
    {
        return app()->runningUnitTests() && ! static::$full;
    }

    /** إيجار المعدات (TAS-2755): معدات بالكمية وبالأرقام التسلسلية، وعقود محجوزة ومؤجَّرة ومتأخرة ومُرجعة بفاتورتها */
    /** المؤثرون (TAS-2848): مؤثران بكود ورابط، وحملتان (ناجحة وغير ناجحة)، وإسناد بعض فواتير الأسبوع وزيارات */
    /** بنرات إعلانية تجريبية (TAS-2838): صور متدرجة بالأبيض والأسود والنص فوقها، في كل مكان */
    private function seedStoreBanners(Establishment $est): void
    {
        $store = OnlineStore::where('establishment_id', $est->id)->orderBy('id')->first();
        // الاختبارات تشغّل السيدر كثيرًا: لا تكتب صورًا على القرص فيها
        if (! $store || ! function_exists('imagewebp') || app()->runningUnitTests()) {
            return;
        }
        $image = function (int $w, int $h, array $from, array $to) use ($est) {
            $im = imagecreatetruecolor($w, $h);
            for ($x = 0; $x < $w; $x++) {
                $t = $x / max(1, $w - 1);
                imageline($im, $x, 0, $x, $h, imagecolorallocate($im, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $from, $to)));
            }
            for ($i = 0; $i < 6; $i++) { // دوائر زخرفية خفيفة
                imagefilledellipse($im, (int) ($w * (0.55 + $i * 0.08)), (int) ($h * ($i % 2 ? 0.3 : 0.75)), (int) ($h * 0.6), (int) ($h * 0.6), imagecolorallocatealpha($im, 255, 255, 255, 112));
            }
            ob_start();
            imagewebp($im, null, 82);
            $path = 'store-banners/'.$est->id.'/'.Str::lower(Str::random(16)).'.webp';
            Storage::disk('local')->put($path, ob_get_clean());

            return $path;
        };
        $dark = [[15, 23, 42], [71, 85, 105]];
        $light = [[226, 232, 240], [148, 163, 184]];
        $cat = Category::where('establishment_id', $est->id)->whereNull('parent_id')->whereHas('products')->orderBy('id')->first();
        $product = OnlineOrderService::catalogQuery($store)->whereNotNull('category_id')->orderBy('id')->first();
        $promo = Promotion::where('establishment_id', $est->id)->where('is_active', true)->whereNull('code')->orderBy('id')->first();
        $rows = [
            ['name' => 'عرض نهاية الأسبوع', 'placement' => 'home', 'target_type' => $promo ? 'promotion' : 'none', 'target_id' => $promo?->id, 'image' => $image(1600, 500, ...$dark), 'image_mobile' => $image(900, 900, ...$dark),
                'title' => 'عروض نهاية الأسبوع', 'title_en' => 'Weekend deals', 'subtitle' => 'خصومات على أصناف مختارة حتى الأحد', 'subtitle_en' => 'Discounts on selected items until Sunday', 'button' => 'تسوّق العرض', 'button_en' => 'Shop the deal'],
            ['name' => 'وصل حديثًا', 'placement' => 'home', 'target_type' => $cat ? 'category' : 'none', 'target_id' => $cat?->id, 'image' => $image(1600, 500, ...$light),
                'title' => $cat ? 'جديد '.$cat->name : 'وصل حديثًا', 'subtitle' => 'اكتشف أحدث المنتجات', 'subtitle_en' => 'Discover the newest products', 'button' => 'اكتشف', 'button_en' => 'Explore'],
            ['name' => 'بنر القسم', 'placement' => 'category_top', 'category_id' => $cat?->id, 'target_type' => $product ? 'product' : 'none', 'target_id' => $product?->id, 'image' => $image(1600, 360, ...$dark),
                'title' => $product ? 'الأكثر طلبًا: '.$product->name : 'الأكثر طلبًا', 'button' => 'اطلبه الآن', 'button_en' => 'Order now'],
            ['name' => 'بين المنتجات', 'placement' => 'category_grid', 'after_row' => 1, 'target_type' => 'none', 'image' => $image(1600, 300, ...$light),
                'title' => 'توصيل مجاني فوق 400 ر.س', 'title_en' => 'Free delivery over SAR 400', 'subtitle' => 'داخل الرياض', 'subtitle_en' => 'Within Riyadh'],
            ['name' => 'صفحة المنتج', 'placement' => 'product', 'target_type' => $cat ? 'category' : 'none', 'target_id' => $cat?->id, 'image' => $image(1600, 400, ...$dark),
                'title' => 'أكمل طلبك بأصناف مشابهة', 'title_en' => 'Complete your order', 'button' => 'تصفّح', 'button_en' => 'Browse'],
            ['name' => 'السلة', 'placement' => 'cart', 'target_type' => 'none', 'image' => $image(1600, 260, ...$light), 'title' => 'أضف 50 ر.س واحصل على توصيل مجاني', 'title_en' => 'Add SAR 50 for free delivery'],
        ];
        foreach ($rows as $i => $r) {
            StoreBanner::create($r + ['online_store_id' => $store->id, 'sort' => $i, 'impressions' => 120 + $i * 37, 'clicks' => 9 + $i * 3]);
        }
    }

    private function seedInfluencers(Establishment $est, User $owner): void
    {
        $tz = config('app.display_timezone');
        $make = function (string $name, string $code, float $pct, string $type, float $value, array $accounts) use ($est, $owner) {
            $promo = Promotion::create(['establishment_id' => $est->id, 'name' => 'كود المؤثر '.$name, 'code' => $code, 'type' => 'percent', 'value' => $pct, 'scope' => 'all', 'is_active' => true, 'created_by' => $owner->id]);

            return Influencer::create(['establishment_id' => $est->id, 'name' => $name, 'phone' => '0550000'.random_int(100, 999), 'accounts' => $accounts,
                'ref' => strtolower($code), 'promotion_id' => $promo->id, 'commission_type' => $type, 'commission_value' => $value, 'is_active' => true]);
        };
        $noura = $make('نورة القحطاني', 'NOURA10', 10, 'percent', 8, ['snapchat' => '@noura.q', 'instagram' => '@noura.q']);
        $fahad = $make('فهد العتيبي', 'FAHAD5', 5, 'fixed', 10, ['tiktok' => '@fahad.reviews']);
        $start = now($tz)->subDays(6)->toDateString();
        $noura->campaigns()->create(['name' => 'سناب الأسبوع', 'starts_on' => $start, 'ends_on' => now($tz)->addDay()->toDateString(), 'ad_cost' => 300, 'target_roas' => 2]);
        $fahad->campaigns()->create(['name' => 'مراجعة تيك توك', 'starts_on' => $start, 'ends_on' => now($tz)->toDateString(), 'ad_cost' => 5000, 'target_roas' => 3]);
        $ids = Invoice::where('establishment_id', $est->id)->where('kind', 'sale')->where('status', 'issued')
            ->where('issued_at', '>=', now()->subDays(6))->orderBy('id')->pluck('id');
        Invoice::whereIn('id', $ids->filter(fn ($id, $k) => $k % 4 === 0))->update(['influencer_id' => $noura->id]);
        Invoice::whereIn('id', $ids->filter(fn ($id, $k) => $k % 9 === 1))->update(['influencer_id' => $fahad->id]);
        foreach (range(0, 6) as $d) {
            DB::table('influencer_visits')->insert([
                ['influencer_id' => $noura->id, 'day' => now($tz)->subDays($d)->toDateString(), 'visits' => 20 + $d * 7],
                ['influencer_id' => $fahad->id, 'day' => now($tz)->subDays($d)->toDateString(), 'visits' => 6 + $d],
            ]);
        }
        $noura->payouts()->create(['amount' => 50, 'paid_on' => now($tz)->subDay()->toDateString(), 'reference' => 'TRX-2024', 'created_by' => $owner->id]);
    }

    private function seedRentals(Establishment $est, User $owner): void
    {
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $owner->branchIds())->orderBy('id')->first();
        $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->whereNotNull('phone')->where('name', 'not like', 'عميل نقدي%')->orderBy('id')->take(4)->get();
        if (! $register || $customers->count() < 4) {
            return;
        }
        $rentals = app(Rentals::class);
        // كل معدة صنف في المخزون (TAS-3019): بطاقة بوصف ومواصفات، والملحقات المقترحة تُربط بعد الإنشاء
        $item = function (array $d, array $serials = [], ?string $desc = null, array $specs = []) use ($est, $rentals) {
            $i = RentalItem::create($d + ['establishment_id' => $est->id, 'tracking' => $serials ? 'serial' : 'quantity', 'quantity' => $serials ? count($serials) : ($d['quantity'] ?? 1)]);
            foreach ($serials as $s) {
                $i->units()->create(['serial' => $s]);
            }
            $rentals->productFor($i);
            RentalCatalog::card($i)->update(['description' => $desc, 'specs' => Product::cleanSpecs(array_map(fn ($r) => ['label' => $r[0], 'value' => $r[1], 'label_en' => $r[2] ?? '', 'value_en' => $r[3] ?? ''], $specs))]);

            return $i;
        };
        $scaffold = $item(['name' => 'سقالة حديد 2م', 'name_en' => '2 m steel scaffold', 'category' => 'سقالات وقوالب', 'quantity' => 60, 'rate_day' => 15, 'rate_week' => 75, 'rate_month' => 250, 'deposit' => 40, 'replacement_value' => 350], [],
            'إطار سقالة مجلفن بارتفاع مترين، يُركّب بالتعشيق دون أدوات، للتشطيبات والدهان والواجهات.',
            [['الارتفاع', '2 م', 'Height', '2 m'], ['العرض', '1.2 م', 'Width', '1.2 m'], ['الحمولة', '250 كغ', 'Load', '250 kg'], ['الخامة', 'حديد مجلفن', 'Material', 'Galvanized steel']]);
        $gen = $item(['name' => 'مولد كهربائي 20 كيلوواط', 'name_en' => '20 kW generator', 'category' => 'مولدات وكهرباء', 'rate_hour' => 45, 'rate_day' => 250, 'rate_week' => 1400, 'rate_month' => 4500, 'deposit' => 2000, 'replacement_value' => 18000], ['GEN-0001', 'GEN-0002', 'GEN-0003'],
            'مولد ديزل صامت للمواقع والمناسبات، بلوحة تحكم رقمية وخزان يكفي يوم عمل كاملًا.',
            [['القدرة', '20 كيلوواط', 'Power', '20 kW'], ['الوقود', 'ديزل', 'Fuel', 'Diesel'], ['الخزان', '60 لترًا', 'Tank', '60 L'], ['الضوضاء', '68 ديسيبل', 'Noise', '68 dB'], ['الوزن', '480 كغ', 'Weight', '480 kg']]);
        $mixer = $item(['name' => 'خلاطة خرسانة', 'name_en' => 'Concrete mixer', 'category' => 'معدات خفيفة', 'rate_day' => 120, 'rate_week' => 650, 'deposit' => 800, 'replacement_value' => 6500], ['MIX-0001', 'MIX-0002'],
            'خلاطة خرسانة كهربائية على عجلات لأعمال الصب الصغيرة والمتوسطة.', [['السعة', '350 لترًا', 'Capacity', '350 L'], ['المحرك', '2.2 كيلوواط', 'Motor', '2.2 kW']]);
        $cable = $item(['name' => 'كابل تمديد 25م', 'name_en' => '25 m extension cable', 'category' => 'مولدات وكهرباء', 'quantity' => 12, 'rate_day' => 15, 'rate_week' => 60, 'deposit' => 50, 'replacement_value' => 250], [],
            'كابل نحاسي مقاوم للماء ببكرة ومقابس صناعية.', [['الطول', '25 م', 'Length', '25 m'], ['المقطع', '3×2.5 مم²', 'Cross-section', '3×2.5 mm²']]);
        RentalCatalog::syncAccessories($gen, [$cable->id]);
        RentalCatalog::syncAccessories($mixer, [$cable->id]);
        $tent = $item(['name' => 'خيمة مناسبات 10×20م', 'name_en' => '10×20 m event tent', 'category' => 'خيام ومظلات', 'quantity' => 6, 'rate_day' => 900, 'rate_week' => 5000, 'deposit' => 1500, 'replacement_value' => 22000]);
        $item(['name' => 'كرسي أفراح مذهّب', 'name_en' => 'Gold banquet chair', 'category' => 'كراسي وطاولات', 'quantity' => 400, 'rate_day' => 6, 'rate_week' => 30, 'deposit' => 10, 'replacement_value' => 120]);

        $tz = config('app.display_timezone');
        $at = fn ($c) => $c->copy()->timezone($tz)->format('Y-m-d H:i');
        $pay = ['cash_register_id' => $register->id, 'method' => 'cash'];
        $base = now()->startOfHour();
        $make = function ($party, $from, $to, array $lines, array $extra = []) use ($rentals, $owner, $register, $at) {
            return $rentals->create($extra + ['branch_id' => $register->branch_id, 'party_id' => $party->id, 'starts_at' => $at($from), 'ends_at' => $at($to), 'fulfilment' => 'pickup', 'lines' => $lines], $owner);
        };
        try {
            // مُرجَع: 5 أيام قبل أسبوعين، ومولد عاد سليمًا، وسقالتان ناقصتان
            \Illuminate\Support\Carbon::setTestNow($base->copy()->subDays(14));
            $done = $make($customers[0], $base->copy()->subDays(14), $base->copy()->subDays(9), [['item_id' => $scaffold->id, 'quantity' => 20], ['item_id' => $gen->id]],
                ['fulfilment' => 'delivery', 'delivery_address' => 'حي الملقا، الرياض', 'delivery_fee' => 200]);
            $rentals->pickup($done, $pay, $owner);
            \Illuminate\Support\Carbon::setTestNow($base->copy()->subDays(9)->addHours(5));
            $done->refresh();
            $sl = $done->lines()->where('rental_item_id', $scaffold->id)->first();
            $rentals->return($done, $pay + ['use_security' => true, 'payments' => [['method' => 'cash', 'amount' => 100000]], 'lines' => [$sl->id => ['condition' => 'missing', 'missing_qty' => 2]]], $owner);

            // متأخر: خلاطة كان موعدها أمس
            \Illuminate\Support\Carbon::setTestNow($base->copy()->subDays(6));
            $late = $make($customers[1], $base->copy()->subDays(6), $base->copy()->subDay(), [['item_id' => $mixer->id]]);
            $rentals->pickup($late, $pay, $owner);

            // مؤجَّر: مولد وسقالات لأسبوع
            \Illuminate\Support\Carbon::setTestNow($base->copy()->subDays(3));
            $active = $make($customers[2], $base->copy()->subDays(3), $base->copy()->addDays(4), [['item_id' => $gen->id], ['item_id' => $scaffold->id, 'quantity' => 30]]);
            $rentals->pickup($active, $pay, $owner);
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
        // محجوز: خيام لحفل بعد يومين بعربون
        $make($customers[3], $base->copy()->addDays(2)->setTime(14, 0), $base->copy()->addDays(3)->setTime(2, 0), [['item_id' => $tent->id, 'quantity' => 2]],
            ['fulfilment' => 'delivery', 'delivery_address' => 'قاعة الياسمين، حي النرجس', 'delivery_fee' => 350, 'down_payment' => ['amount' => 500] + $pay, 'notes' => 'التركيب قبل الحفل بست ساعات']);
    }
}
