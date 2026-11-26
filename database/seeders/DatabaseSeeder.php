<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/** بيانات تجريبية لعرض النظام */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $est = Establishment::create([
            'name' => 'مؤسسة سبيل التجارية',
            'name_en' => 'Sabeel Trading Est.',
            'vat_number' => '300000000000003',
            'cr_number' => '1010000000',
            'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد'],
        ]);

        $roles = Role::seedDefaults($est->id);

        $owner = User::create([
            'establishment_id' => $est->id,
            'name' => 'مدير النظام',
            'email' => 'admin@sabeel.test',
            'phone' => '0500000000',
            'role' => 'owner',
            'password' => 'Admin@123',
        ]);
        $cashier = User::create([
            'establishment_id' => $est->id,
            'name' => 'كاشير الفرع الرئيسي',
            'email' => 'cashier@sabeel.test',
            'role' => 'cashier',
            'role_id' => $roles['كاشير']->id,
            'password' => 'Cashier@123',
        ]);

        $employee = User::create([
            'establishment_id' => $est->id,
            'name' => 'موظف الصالة',
            'email' => 'employee@sabeel.test',
            'role' => 'employee',
            'role_id' => $roles['موظف صالة']->id,
            'password' => 'Employee@123',
        ]);
        $storekeeper = User::create([
            'establishment_id' => $est->id,
            'name' => 'أمين المستودع',
            'email' => 'store@sabeel.test',
            'role' => 'storekeeper',
            'role_id' => $roles['أمين مستودع']->id,
            'password' => 'Store@123',
        ]);

        $retail = Activity::create(['establishment_id' => $est->id, 'name' => 'التجزئة', 'mode' => 'retail']);
        Activity::create(['establishment_id' => $est->id, 'name' => 'المطعم', 'mode' => 'restaurant', 'is_active' => false]);

        $bank = FinancialAccount::create([
            'establishment_id' => $est->id, 'type' => 'bank', 'name' => 'مصرف الراجحي - الحساب الجاري',
            'bank_name' => 'مصرف الراجحي', 'iban' => 'SA0380000000608010167519',
        ]);
        $bank2 = FinancialAccount::create([
            'establishment_id' => $est->id, 'type' => 'bank', 'name' => 'البنك الأهلي - المبيعات',
            'bank_name' => 'البنك الأهلي السعودي', 'iban' => 'SA4410000001234567891234',
        ]);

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
                $owner->id => ['role' => 'owner'], $cashier->id => ['role' => 'cashier'],
                $employee->id => ['role' => 'employee'], $storekeeper->id => ['role' => 'storekeeper'],
            ]);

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
        $this->seedTodayMovements($est, $owner);
    }

    private function seedCatalog(Establishment $est): void
    {
        $catalog = [
            'إلكترونيات' => [['سماعة بلوتوث', 149], ['شاحن سريع 25 واط', 79], ['كيبل USB-C', 29]],
            'أدوات منزلية' => [['غلاية كهربائية', 119], ['طقم أكواب 6 قطع', 59]],
            'ملابس' => [['تيشيرت قطن', 45], ['شماغ', 120]],
        ];
        $locations = $est->locations()->get();
        $sku = 1000;

        foreach ($catalog as $categoryName => $items) {
            $category = Category::create(['establishment_id' => $est->id, 'name' => $categoryName]);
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
}
