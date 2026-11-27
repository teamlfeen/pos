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
use App\Models\Location;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\Role;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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
            'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد', 'building_number' => '2322',
                'additional_number' => '8228', 'postal_code' => '12214', 'short_address' => 'RRRD2929', 'business_category_en' => 'Retail'],
        ]);

        \App\Models\TaxRate::seedDefaults($est->id);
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
            'bank_name' => 'مصرف الراجحي', 'iban' => 'SA0380000000608010167519', 'balance' => 25000, // رصيد افتتاحي
        ]);
        $bank2 = FinancialAccount::create([
            'establishment_id' => $est->id, 'type' => 'bank', 'name' => 'البنك الأهلي - المبيعات',
            'bank_name' => 'البنك الأهلي السعودي', 'iban' => 'SA4410000001234567891234', 'balance' => 10000,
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

        if (! app()->runningUnitTests()) {
            $this->seedSalesHistory($cashier);
            $this->seedTransfers($owner);
            $this->seedAccountTransfers($owner);
        }
    }

    /** تحويلات بين الحسابات: إيداع نقدية صندوق في البنك، وتحويل بين بنكين برسوم، وواحد ملغي */
    private function seedAccountTransfers(User $owner): void
    {
        $svc = app(\App\Services\AccountTransferService::class);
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
        $svc = app(\App\Services\StockTransferService::class);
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
        $purchases = app(\App\Services\PurchaseService::class);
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
                \App\Models\CashMovement::create([
                    'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id,
                    'direction' => 'out', 'method' => 'transfer', 'amount' => $amount, 'financial_account_id' => FinancialAccount::where('type', 'bank')->value('id'),
                    'reference' => 'TRX-'.rand(10000, 99999), 'category' => 'expense', 'expense_type' => $type,
                    'description' => \App\Models\CashMovement::EXPENSE_TYPES[$type].' — '.$register->branch->name, 'user_id' => $owner->id,
                ]);
            }
        }
    }

    /** أوامر مخزون تجريبية: إنتاج سلال هدايا في كل موقع، تعبئة، وإتلاف */
    private function seedStockOrders(Establishment $est, User $owner): void
    {
        $orders = app(\App\Services\StockOrderService::class);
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
    private function seedSalesHistory(User $cashier): void
    {
        $sales = app(SaleService::class);
        $sessions = app(RegisterSessionService::class);
        $products = Product::with('branchPrices')->get();
        $registers = CashRegister::with('terminals')->where('code', 'POS2')->get();
        DB::table('stock_levels')->update(['quantity' => DB::raw('quantity + 200')]);
        $individual = Party::where('name', 'محمد العتيبي')->first();
        $company = Party::where('name', 'like', 'شركة الأفق%')->first();
        $bank = FinancialAccount::where('type', 'bank')->first();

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
                $invoice->update(['issued_at' => $when, 'created_at' => $when]);
                foreach ($invoice->items()->whereNotNull('warranty_months')->get() as $item) {
                    $item->update(['warranty_ends_on' => $when->copy()->addMonthsNoOverflow((int) $item->warranty_months)->toDateString()]);
                }
                CashMovement::where('source_type', 'invoice')->where('source_id', $invoice->id)->update(['created_at' => $when]);
            }
            $sessions->close($session->fresh(), (float) $sessions->summary($session)['expected_cash'], $cashier);
        }
        // نرجّع بعض الأصناف تحت حد الطلب للتنبيه
        DB::table('stock_levels')->whereIn('product_id', $products->take(2)->pluck('id'))->update(['quantity' => 3]);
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

        // الضمان: وكلاء + أصناف بضمان على المحل أو الوكيل
        $agent = \App\Models\WarrantyAgent::create([
            'establishment_id' => $est->id, 'name' => 'شركة الإلكترونيات المتحدة', 'brand' => 'سامسونج', 'phone' => '920000123',
            'city' => 'الرياض', 'address' => 'طريق الملك فهد', 'service_center' => 'مركز صيانة سامسونج — طريق الملك فهد، الرياض', 'cr_number' => '1010123456',
        ]);
        $agent2 = \App\Models\WarrantyAgent::create([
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
