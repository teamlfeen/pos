<?php

namespace App\Platform;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\InsuranceCompany;
use App\Models\Invoice;
use App\Models\MedicalClinic;
use App\Models\MedicalVisit;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\ProductUnit;
use App\Models\Promotion;
use App\Models\Quotation;
use App\Models\RentalItem;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\VehicleLead;
use App\Services\GymMemberships;
use App\Services\HomeServices;
use App\Services\MenuOrdering;
use App\Services\Medical;
use App\Services\QuotationService;
use App\Services\RegisterSessionService;
use App\Services\RentalCatalog;
use App\Services\Rentals;
use App\Services\SaleService;
use App\Services\StockService;
use App\Services\StoreLook;
use App\Support\ActivityCatalog;
use App\Support\Addons;
use App\Support\DocumentNumber;
use App\Support\Gifting;
use App\Support\MenuDesign;
use App\Support\ProductImage;
use App\Support\StoreDomain;
use App\Support\Vehicles;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * حسابات المعاينة (TAS-3060): منشأة لكل قطاع بمالك ودخول، ومتجر إلكتروني منشور، وأصناف بصور ورصيد، وعملاء، ومبيعات في وردية مفتوحة.
 * البيانات في database/data/demo-accounts.php والصور في database/data/demo. الحساب الموجود لا يُمس (البريد هو المفتاح).
 */
class DemoAccounts
{
    public const DOMAIN = 'demo.lfeen.com';

    /** رقم التواصل في المعرض التجريبي (طلب حسن): لا يُعرض رقم قد يكون لشخص حقيقي */
    public const NO_PHONE = '0000000000';

    /** أنشطة النادي الرياضي: باقات ومشتركون وبوابة بدل المتجر */
    public const GYM_KINDS = ['gym', 'fitness_studio', 'sports_academy'];

    public static function profiles(): array
    {
        return require database_path('data/demo-accounts.php');
    }

    public static function email(string $key): string
    {
        return $key.'@'.self::DOMAIN;
    }

    public static function slug(string $key): string
    {
        return 'demo-'.$key;
    }

    /**
     * كل خطوة تعمل فقط إن لم يكن ناتجها موجودًا، فالحساب الذي انقطع إنشاؤه يكتمل بتشغيل الأمر مرة أخرى، والمكتمل (له متجر) لا يُمس.
     * روابط المعاينة (TAS-3176) تنشئ حسابًا مستقلًا من بيانات القالب: as = مفتاح الحساب (البريد والرابط)، وkind = النشاط المختار،
     * وstore = هل يُنشأ المتجر الإلكتروني.
     *
     * @param  array{as?:string, kind?:string, store?:bool}  $opt
     * @return array{status:string, email:string, store:?string, name:string}
     */
    public function create(string $key, string $password, array $opt = []): array
    {
        $p = self::profiles()[$key] ?? throw new \InvalidArgumentException("Unknown demo account [{$key}]");
        $as = $opt['as'] ?? $key;
        // النادي (TAS-3618) لا متجر له: بوابة مشتركيه على fit تُنشأ مع المنشأة
        $withStore = $opt['store'] ?? ! in_array($opt['kind'] ?? $p['kind'], self::GYM_KINDS, true);
        $email = self::email($as);
        $owner = User::where('email', $email)->first();
        if ($owner && ($withStore ? OnlineStore::where('establishment_id', $owner->establishment_id)->exists() : Invoice::where('establishment_id', $owner->establishment_id)->exists())) {
            // المعرض المكتمل يُستكمل بأسطوله وطلباته (TAS-3174) دون مساس بما أنشأه الزائر
            $added = $p['kind'] === 'car_dealer' && $this->showroom($owner);
            // منيو المطعم والمقهى (TAS-3958) يُستكمل في الحساب القائم أيضًا
            $added = $this->restaurantMenu($owner->establishment, $key) || $added;
            // خامات المقهى ووصفاته (TAS-3963) تُستكمل في الحساب القائم أيضًا
            $added = $this->rawStock($owner->establishment->refresh(), $key) || $added;
            $this->rawOptions($owner->establishment, $key);
            $added = $this->overheads($owner->establishment->refresh(), $key) || $added;
            // مبيعات 12 أسبوعًا لدوران المخزون (TAS-3968) في الحساب القائم أيضًا
            $added = $this->turnover($owner->establishment->refresh(), $key) || $added;
            $added = $this->atReorderPoint($owner->establishment->refresh(), $key) || $added;

            return ['status' => $added ? 'completed' : 'exists', 'email' => $email, 'name' => $p['name'][0], 'store' => $this->storeUrl($owner->establishment_id)];
        }
        $status = $owner ? 'completed' : 'created';
        if (! $owner) {
            $kind = $opt['kind'] ?? $p['kind'];
            $sector = ActivityCatalog::sectorOf($kind);
            $plan = Plan::where('is_active', true)->orderByDesc('price_monthly')->first() ?? Plan::orderBy('sort')->firstOrFail();
            $owner = app(StoreProvisioner::class)->create([
                'store_name' => $p['name'][0], 'store_name_other' => $p['name'][1], 'owner_name' => $p['owner'], 'email' => $email, 'password' => $password,
                'phone' => '05'.str_pad((string) (50000000 + crc32($as) % 49999999), 8, '0', STR_PAD_LEFT), 'business_mode' => ActivityCatalog::SECTORS[$sector]['mode'] ?? 'retail', 'business_kind' => $kind,
            ], $plan, 'yearly', 365);
            $owner->forceFill(['email_verified_at' => now()])->save();
        }
        $est = $owner->establishment;
        $est->update(['addons' => array_values(array_unique([...($est->addons ?? []), ...($withStore ? ['online_store'] : [])])),
            'vat_number' => '3'.str_pad((string) (crc32('vat'.$key) % 1000000000), 12, '0', STR_PAD_LEFT).'03', 'cr_number' => '10'.str_pad((string) (crc32('cr'.$key) % 100000000), 8, '0', STR_PAD_LEFT)]);
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->firstOrFail();
        if (! $register->openSession) {
            app(RegisterSessionService::class)->open($register, 500, $owner);
            $register->refresh();
        }

        $products = Product::where('establishment_id', $est->id)->where('sku', 'like', 'D%')->orderBy('sku')->get()->all()
            ?: $this->products($est->id, $key, $p, $register, $owner);
        if ($p['kind'] === 'car_dealer' && ! Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'CAMRY-23')->exists()) {
            $this->vehicles($est->id);
        }
        if (in_array($p['kind'], Gifting::KINDS, true) && ! DB::table('product_modifier_group')->whereIn('product_id', Product::where('establishment_id', $est->id)->select('id'))->exists()) {
            $this->gifting($est);
        }
        if ($p['kind'] === 'medical_center' && ! MedicalVisit::where('establishment_id', $est->id)->exists()) {
            $this->medical($est, $owner, $register);
        }
        if (! empty($p['rent']) && ! RentalItem::where('establishment_id', $est->id)->exists()) {
            $this->rentals($products);
        }
        $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('code', 'like', 'C-%')->get()->all() ?: $this->customers($est->id);
        // الخامات والوصفات قبل مبيعات المعاينة، فتخصم المبيعات خاماتها (TAS-3963)
        $this->rawStock($est->refresh(), $key);
        if (empty($p['rent']) && ! Invoice::where('establishment_id', $est->id)->exists()) {
            $this->sales($register, $owner, $customers, $products);
        }
        $this->turnover($est->refresh(), $key);
        $this->atReorderPoint($est->refresh(), $key);
        $this->overheads($est->refresh(), $key);
        if (in_array($p['kind'], self::GYM_KINDS, true) && ! GymPlan::where('establishment_id', $est->id)->exists()) {
            $this->gym($est, $owner, $register, $customers);
        }
        if ($withStore) {
            OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'slug' => self::slug($as),
                'name' => $p['name'][0], 'is_active' => true, 'pickup' => true, 'require_login' => false, 'phone' => $owner->phone,
                // الهدايا والورد (TAS-2934): التوصيل مفعّل لتظهر مواعيد التسليم للمُهدى إليه
                ...(in_array($p['kind'], Gifting::KINDS, true) ? ['delivery' => true, 'delivery_fee' => 25] : [])]);
        }
        if ($p['kind'] === 'car_dealer') {
            $this->showroom($owner);
        }
        if ($p['kind'] === 'home_maintenance') {
            $this->homeServices($est);
        }
        $this->restaurantMenu($est, $key);
        $this->rawOptions($est, $key);
        // حساب تجربة (TAS-3182): الدفع بوضع التجربة، ولا رسائل حقيقية، والرموز 111111
        DemoStores::make($est->refresh(), null, $withStore);

        return ['status' => $status, 'email' => $email, 'name' => $p['name'][0], 'store' => $this->storeUrl($est->id)];
    }

    private function storeUrl(?int $estId): ?string
    {
        $est = Establishment::find($estId);
        if ($est && GymMemberships::portal($est)) {
            return GymMemberships::portalUrl($est); // بوابة النادي على fit (TAS-3618)
        }
        $slug = OnlineStore::where('establishment_id', $estId)->shops()->value('slug');

        return $slug ? StoreDomain::route('store.show', $slug) : null;
    }

    /** الأصناف بتصنيفاتها وصورها، والمخزنية برصيد افتتاحي في موقع البيع */
    private function products(int $estId, string $key, array $p, CashRegister $register, User $owner): array
    {
        $out = [];
        $n = 0;
        foreach ($p['items'] as $catName => $items) {
            $cat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => $catName]);
            foreach ($items as $row) {
                [$ar, $en, $price] = $row;
                $type = $row[4] ?? 'stock';
                // العمود السادس: بيانات الدواء (TAS-2980)، وstock يغيّر الرصيد الافتتاحي
                $extra = $row[5] ?? [];
                $qty = $extra['stock'] ?? null;
                unset($extra['stock']);
                $product = Product::create(['establishment_id' => $estId, 'category_id' => $cat->id, 'sku' => 'D'.str_pad((string) (++$n), 3, '0', STR_PAD_LEFT),
                    'name' => $ar, 'name_en' => $en, 'type' => $type, 'price' => $price, 'cost' => round($price * 0.6, 2), 'is_active' => true, 'is_sellable' => true] + $extra);
                $img = database_path("data/demo/img/{$key}/{$n}.webp");
                if (is_file($img)) {
                    ProductImage::store($product, $this->file($img));
                    // صورة التصنيف في المتجر: صورة أول صنف فيه
                    if (! $cat->image_path) {
                        ProductImage::storeCategory($cat, $this->file($img));
                        $cat->refresh();
                    }
                }
                if ($type === 'stock' && ($qty ?? 1) > 0) {
                    app(StockService::class)->move($register->location_id, $product, $qty ?? 25 + ($n * 7) % 40, 'manual_fill', null, $owner, (float) $product->cost);
                }
                $out[] = $product->refresh();
            }
        }

        return $out;
    }

    /**
     * الصيانة المنزلية (TAS-3953): الأجهزة بخدمة الفحص أقلَّ خدمة، وأقل مبلغ للزيارة، ومنطقتان حول المركز في الرياض
     * (الداخل بلا رسوم، والضواحي برسوم زيارة)، وخصم العدد على المكيفات. لا يُمس إعداد موجود.
     */
    private function homeServices(Establishment $est): void
    {
        $center = HomeServices::center($est->id);
        if (! $center || HomeServices::settings($center)['devices']) {
            return;
        }
        $en = ['مكيفات سبليت' => 'Split ACs', 'مكيفات شباك' => 'Window ACs', 'غسالات' => 'Washing machines', 'ثلاجات' => 'Refrigerators', 'قطع غيار' => 'Spare parts'];
        $cats = Category::where('establishment_id', $est->id)->whereIn('name', array_slice(array_keys($en), 0, 4))->orderBy('id')->get();
        Category::where('establishment_id', $est->id)->whereIn('name', array_keys($en))->whereNull('name_en')->get()->each(fn ($c) => $c->update(['name_en' => $en[$c->name]]));
        HomeServices::save($center, [
            'devices' => $cats->map(fn ($c) => ['category_id' => $c->id, 'base_product_id' => Product::where('category_id', $c->id)->where('type', 'service')->orderBy('price')->value('id')])->all(),
            'min_visit' => 100, 'origin' => ['lat' => 24.6907, 'lng' => 46.6855],
            'zones' => [['name' => 'داخل الرياض', 'shape' => 'circle', 'radius' => 15, 'fee' => 0], ['name' => 'ضواحي الرياض', 'shape' => 'circle', 'radius' => 35, 'fee' => 50]],
        ]);
        Promotion::firstOrCreate(['establishment_id' => $est->id, 'name' => 'خصم العدد على المكيفات'], ['type' => 'qty_tiers', 'value' => 0, 'scope' => 'categories', 'is_active' => true,
            'category_ids' => $cats->filter(fn ($c) => str_starts_with($c->name, 'مكيفات'))->pluck('id')->values()->all(), 'tiers' => [['min' => 3, 'percent' => 10], ['min' => 5, 'percent' => 15]]]);
    }

    /**
     * منيو المطعم والمقهى (TAS-3958): يطلب منه العميل مباشرة (محلي، واستلام من المحل أو من السيارة، وتوصيل في دائرة 10 كم)،
     * بنمط تطبيقات الطلب، وأصنافه بالوصف والسعرات والقيم الغذائية (الكافيين والملح) ومسببات الحساسية والإضافات وما يُطلب معها.
     * يعمل مرة واحدة لكل حساب (العلامة settings.demo_menu)، فيُستكمل به حساب المعاينة القائم ولو حُفظت طرق طلبه من قبل،
     * وما يضبطه التاجر بعده لا يُمس.
     */
    private function restaurantMenu(Establishment $est, string $key): bool
    {
        $data = (require database_path('data/demo-menu.php'))[$key] ?? null;
        $branch = $est->branches()->orderBy('id')->first();
        if (! $data || ! $branch || ! empty(((array) $est->settings)['demo_menu'])) {
            return false;
        }
        $products = Product::where('establishment_id', $est->id)->whereIn('name_en', array_keys($data['items']))->get()->keyBy('name_en');
        foreach ($data['cats'] as $ar => $en) {
            Category::where(['establishment_id' => $est->id, 'name' => $ar])->whereNull('name_en')->update(['name_en' => $en]);
        }
        foreach ($data['items'] as $en => [$desc, $descEn, $cal, $nutrition, $allergens, $tags]) {
            $products->get($en)?->update(['description' => $desc, 'description_en' => $descEn, 'calories' => $cal, 'nutrition' => ['energy' => $cal] + $nutrition,
                'allergens' => $allergens ?: null, 'menu_tags' => $tags ?: null, 'menu_note' => true]);
        }
        foreach ($data['groups'] as $i => [$name, $nameEn, $min, $max, $options, $items]) {
            $group = ModifierGroup::firstOrCreate(['establishment_id' => $est->id, 'name' => $name], ['name_en' => $nameEn, 'min_select' => $min, 'max_select' => $max, 'sort' => $i, 'is_active' => true]);
            foreach ($options as $j => $o) {
                $group->options()->firstOrCreate(['name' => $o[0]], ['name_en' => $o[1], 'price' => $o[2], 'is_default' => $o[3] ?? false, 'sort' => $j, 'is_active' => true]);
            }
            foreach ($items as $en) {
                $products->get($en)?->modifierGroups()->syncWithoutDetaching([$group->id]);
            }
        }
        foreach ($data['with'] as $en => $related) {
            foreach ($related as $sort => $r) {
                if (($a = $products->get($en)) && ($b = $products->get($r))) {
                    ProductRelation::firstOrCreate(['establishment_id' => $est->id, 'product_id' => $a->id, 'related_id' => $b->id, 'kind' => 'complement'], ['sort' => $sort]);
                }
            }
        }
        $branch->update(['lat' => $branch->lat ?? 24.7136, 'lng' => $branch->lng ?? 46.6753]);
        MenuOrdering::save($branch->refresh(), [
            'dine_in' => ['on' => true, 'minutes' => 15, 'seating' => array_keys(MenuOrdering::SEATING), 'guests' => true],
            'pickup' => ['on' => true, 'minutes' => 20, 'timing' => 'both'], 'curbside' => ['on' => true, 'minutes' => 20],
            'delivery' => ['on' => true, 'minutes' => 45, 'fee' => 10, 'min' => 30, 'zones' => [['name' => 'حتى 10 كم', 'shape' => 'circle', 'radius' => 10, 'fee' => 10, 'min' => 30]]],
            'accept' => 'auto',
        ]);
        MenuDesign::save($est, null, MenuDesign::applyTemplate(MenuDesign::defaults($est), 'app'));
        $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['demo_menu' => true])])->save();

        return true;
    }

    /**
     * خامات المعاينة (TAS-3963، database/data/demo-raw.php): موردون، وخامات غير معروضة للبيع بأصغر وحدة ووحدة شراء افتراضية
     * ومورد مفضل وحد طلب ورصيد افتتاحي، ووصفة لكل منتج محضَّر بتكلفتها، و«الطلبيات الذكية» ترسل أوامر الشراء للموردين كل صباح.
     */
    private function rawStock(Establishment $est, string $key): bool
    {
        $data = (require database_path('data/demo-raw.php'))[$key] ?? null;
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        $location = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->orderBy('id')->value('location_id');
        if (! $data || ! $owner || ! $location) {
            return false;
        }
        // الحساب القائم يأخذ الخامات الجديدة فقط، ولا تُعاد وصفاته ولا إعداداته التي ربما عدّلها التاجر
        $first = empty(((array) $est->settings)['demo_raw']);
        $cat = Category::firstOrCreate(['establishment_id' => $est->id, 'name' => 'الخامات'], ['name_en' => 'Raw materials']);
        $suppliers = array_map(fn ($s) => Party::firstOrCreate(['establishment_id' => $est->id, 'name' => $s[0]], ['kind' => 'company', 'is_supplier' => true, 'phone' => $s[1], 'email' => $s[2]]), $data['suppliers']);
        $raw = [];
        foreach ($data['raw'] as $sku => [$ar, $en, $unit, $cost, [$buy, $factor, $buyCost], $sup, $reorder, $qty, $storage]) {
            $p = Product::firstOrCreate(['establishment_id' => $est->id, 'sku' => $sku], ['category_id' => $cat->id, 'name' => $ar, 'name_en' => $en, 'type' => 'stock', 'unit' => $unit,
                'price' => 0, 'cost' => $cost, 'is_active' => true, 'is_sellable' => false, 'is_purchasable' => true, 'preferred_supplier_id' => $suppliers[$sup]->id, 'storage' => $storage]);
            ProductUnit::firstOrCreate(['product_id' => $p->id, 'name' => $buy], ['establishment_id' => $est->id, 'factor' => $factor, 'cost' => $buyCost, 'is_default_purchase' => true]);
            if (! DB::table('stock_levels')->where(['location_id' => $location, 'product_id' => $p->id])->exists()) {
                app(StockService::class)->move($location, $p, $qty, 'manual_fill', null, $owner, $cost);
            }
            DB::table('stock_levels')->where(['location_id' => $location, 'product_id' => $p->id])->update(['reorder_level' => $reorder]);
            $raw[$sku] = $p;
        }
        if (! $first) {
            return false;
        }
        $products = Product::where('establishment_id', $est->id)->whereIn('name_en', array_keys($data['recipes']))->get()->keyBy('name_en');
        foreach ($data['recipes'] as $en => $rows) {
            if ($p = $products->get($en)) {
                $p->components()->sync(collect($rows)->mapWithKeys(fn ($q, $sku) => [$raw[$sku]->id => ['quantity' => $q]])->all());
                $p->update(['cost' => $p->load('components')->bundleCost()]);
            }
        }
        $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['demo_raw' => true, 'smart_reorder' => ['mode' => 'send', 'target' => 30]])])->save();
        \App\Support\Addons::enableFor($est, 'smart_purchasing');

        return true;
    }

    /**
     * مصروفات المقهى التجريبي لهذا الشهر (TAS-3967): الرواتب والإيجار والكهرباء على فرعه من حساب البنك بنسب من مبيعاته، ووقت تحضير كل صنف محضَّر،
     * فيعرض تقرير «ربحية الأصناف» نصيب كل مشروب منها وصافي ربحه الحقيقي.
     */
    private function overheads(Establishment $est, string $key): bool
    {
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->orderBy('id')->first();
        if (! isset((require database_path('data/demo-raw.php'))[$key]) || ! empty(((array) $est->settings)['demo_overheads']) || ! $owner || ! $register) {
            return false;
        }
        // بنسب مقهى نموذجي من صافي مبيعات الشهر، فيبقى التقرير واقعيًا مهما كان حجم مبيعات المعاينة
        $tz = config('app.display_timezone');
        $sales = (float) DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where(['invoices.establishment_id' => $est->id, 'invoices.branch_id' => $register->branch_id, 'invoices.status' => 'issued'])->whereIn('invoices.kind', ['sale', 'return'])
            ->where('invoices.issued_at', '>=', now($tz)->startOfMonth()->setTimezone(config('app.timezone')))
            ->sum(DB::raw("(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE -1 END) * (invoice_items.line_total - invoice_items.vat)"));
        if ($sales <= 0) {
            return false;
        }
        $bank = FinancialAccount::where(['establishment_id' => $est->id, 'type' => 'bank', 'is_active' => true])->orderBy('id')->first()
            ?? FinancialAccount::create(['establishment_id' => $est->id, 'type' => 'bank', 'name' => 'البنك', 'is_active' => true]);
        $month = now($tz)->locale('ar')->translatedFormat('F Y');
        foreach (['salaries' => [0.22, 'رواتب الموظفين'], 'rent' => [0.08, 'إيجار المحل'], 'utilities' => [0.03, 'فاتورة الكهرباء والماء']] as $type => [$ratio, $label]) {
            CashMovement::create([
                'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'direction' => 'out', 'method' => 'transfer', 'category' => 'expense', 'expense_type' => $type,
                'amount' => round($sales * $ratio, 2), 'financial_account_id' => $bank->id, 'description' => $label.' — '.$month, 'user_id' => $owner->id,
            ]);
        }
        // وقت التحضير: المشروب بخطوات أكثر يأخذ وقتًا أطول، والجاهز (الكرواسون والكعك) نصف دقيقة
        Product::with('components')->where('establishment_id', $est->id)->where('is_sellable', true)->whereNull('prep_minutes')->get()
            ->each(fn ($p) => $p->update(['prep_minutes' => $p->components->isEmpty() ? 0.5 : ($p->components->count() >= 4 ? 3 : 2)]));
        $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['demo_overheads' => true])])->save();

        return true;
    }

    /** خيارات المنتج التي تخصم خامة أو تحل محل خامة الوصفة (حليب الشوفان بدل الطازج)، بعد إنشاء مجموعات المنيو */
    private function rawOptions(Establishment $est, string $key): void
    {
        $data = (require database_path('data/demo-raw.php'))[$key] ?? null;
        if (! $data) {
            return;
        }
        $raw = Product::where('establishment_id', $est->id)->whereIn('sku', array_keys($data['raw']))->pluck('id', 'sku');
        // نوع الخامة (TAS-3963): التغليف للوصفة فقط، ومستهلكات التشغيل تُصرف بالجرد، وتُضبط في الحساب القائم أيضًا
        foreach ($data['kinds'] ?? [] as $kind => $skus) {
            Product::where('establishment_id', $est->id)->where('is_sellable', false)->whereIn('sku', $skus)->update(['material_kind' => $kind]);
        }
        // الاختيار السريع للإضافة المجانية (TAS-3965)
        if (($free = array_values(array_filter(array_map(fn ($f) => isset($raw[$f[0]]) ? [$raw[$f[0]], $f[1]] : null, $data['free'] ?? [])))) && empty(((array) $est->settings)['free_quick'])) {
            $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['free_quick' => $free])])->save();
        }
        foreach ($data['options'] as [$group, $name, $sku, $qty, $replaces]) {
            if (isset($raw[$sku])) {
                ModifierOption::whereHas('group', fn ($g) => $g->where(['establishment_id' => $est->id, 'name' => $group]))->where('name', $name)
                    ->update(['product_id' => $raw[$sku], 'quantity' => $qty, 'replaces_id' => $replaces ? ($raw[$replaces] ?? null) : null]);
            }
        }
    }

    private function file(string $path): UploadedFile
    {
        return new UploadedFile($path, basename($path), mime_content_type($path) ?: 'image/webp', null, true);
    }

    private function customers(int $estId): array
    {
        $names = ['عبدالرحمن السالم', 'سارة المالكي', 'ناصر الحربي', 'منى العمري', 'يوسف الجهني'];

        return array_map(fn ($name, $i) => Party::create(['establishment_id' => $estId, 'kind' => 'individual', 'code' => 'C-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'name' => $name,
            'is_customer' => true, 'phone' => '05'.(55100200 + $i * 1111)]), $names, array_keys($names));
    }

    /** ست فواتير نقدية (بعميل وبدونه) ليظهر في التقارير ولوحة التحكم شيء */
    private function sales(CashRegister $register, User $owner, array $customers, array $products): void
    {
        if (! $products) {
            return;
        }
        // الدواء الذي يُصرف بوصفة والصنف النافد لا يدخلان في مبيعات المعاينة
        $products = array_values(array_filter($products, fn (Product $p) => ! $p->rx_required
            && ($p->type !== 'stock' || DB::table('stock_levels')->where('product_id', $p->id)->where('quantity', '>', 0)->exists())));
        if (! $products) {
            return;
        }
        $sales = app(SaleService::class);
        $est = $register->branch->establishment;
        foreach (range(0, 5) as $i) {
            $items = [['product_id' => $products[$i % count($products)]->id, 'quantity' => 1 + $i % 3]];
            if (count($products) > 1) {
                $items[] = ['product_id' => $products[($i * 3 + 1) % count($products)]->id, 'quantity' => 1];
            }
            $total = round(array_sum(array_column($sales->priceLines($est, $items, $register->branch_id), 'line_total')), 2);
            $sales->create($register, ['party_id' => $i % 2 ? $customers[$i % count($customers)]->id : null, 'items' => $items,
                'payments' => [['method' => 'cash', 'amount' => $total]]], $owner);
        }
    }

    /**
     * دوران المخزون في المقهى والسوبرماركت (TAS-3968): مبيعات فعلية لآخر 12 أسبوعًا بمستويات سرعة مختلفة
     * (يوميًا، وكل ثلاثة أيام، ونادرًا، ولا شيء)، ورصيد يكفي الأصناف السريعة أيامًا قليلة فتبلغ حد الطلب،
     * ومورد مفضل لكل صنف في السوبرماركت ودفعة تنتهي صلاحيتها قريبًا. مرة واحدة لكل حساب.
     */
    private function turnover(Establishment $est, string $key): bool
    {
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        $register = CashRegister::with('branch')->whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->where('is_active', true)->where('is_channel', false)->orderBy('id')->first();
        if (! in_array($key, ['cafe', 'supermarket'], true) || ! empty(((array) $est->settings)['demo_turnover']) || ! $owner || ! $register) {
            return false;
        }
        $loc = $register->location_id;
        $stock = app(StockService::class);
        $products = Product::with('components')->where('establishment_id', $est->id)->where('is_sellable', true)->where('is_active', true)
            ->whereNull('parent_id')->where('has_variants', false)->whereIn('type', ['stock', 'made'])->where('rx_required', false)->orderBy('id')->get()
            ->filter(fn (Product $p) => $p->type === 'stock' || $p->components->isNotEmpty())->values();
        if ($products->isEmpty()) {
            return false;
        }
        if ($key === 'supermarket') {
            $suppliers = Party::where('establishment_id', $est->id)->where('is_supplier', true)->orderBy('id')->take(2)->get();
            if ($suppliers->isEmpty()) {
                $suppliers = collect([['مؤسسة التوزيع الغذائي', '0500000101'], ['شركة المواد الاستهلاكية', '0500000102']])
                    ->map(fn ($s, $i) => Party::create(['establishment_id' => $est->id, 'kind' => 'company', 'code' => 'S-D'.($i + 1), 'name' => $s[0], 'is_supplier' => true, 'is_customer' => false, 'phone' => $s[1]]));
            }
            $products->where('type', 'stock')->values()->each(fn ($p, $i) => $p->preferred_supplier_id ?: $p->update(['preferred_supplier_id' => $suppliers[$i % $suppliers->count()]->id]));
            \App\Support\Addons::enableFor($est, 'smart_purchasing');
        }

        // خطة البيع: الصف i سريع أو متوسط أو بطيء أو لا يُباع، والكمية تتغير قليلًا بين الأيام
        $tier = fn (int $i) => ['fast', 'fast', 'fast', 'medium', 'medium', 'medium', 'slow', 'slow', 'none', 'none'][$i % 10];
        $plan = [];
        $need = [];
        $fastRaw = [];
        foreach (range(84, 1) as $d) {
            foreach ($products as $i => $p) {
                $q = match ($tier($i)) {
                    'fast' => 2 + ($i + $d) % 3,
                    'medium' => ($d + $i) % 3 === 0 ? 1 + ($i + $d) % 2 : 0,
                    'slow' => ($d + $i) % 21 === 0 ? 1 : 0,
                    default => 0,
                };
                if (! $q) {
                    continue;
                }
                $plan[$d][] = ['product_id' => $p->id, 'quantity' => $q];
                foreach ($p->type === 'stock' ? [[$p, 1.0]] : $p->components->map(fn ($c) => [$c, (float) $c->pivot->quantity])->all() as [$item, $per]) {
                    $need[$item->id] = ($need[$item->id] ?? 0) + $q * $per;
                    if ($tier($i) === 'fast') {
                        $fastRaw[$item->id] = true;
                    }
                }
            }
        }
        // رصيد يكفي الخطة، ويبقى للسريع نحو 4 أيام وللباقي نحو 40 يومًا
        $items = Product::whereIn('id', array_keys($need))->get()->keyBy('id');
        $today = now()->startOfDay();
        // أصناف المعاينة «قديمة» حتى لا يُحسب ما لم يُبع منها جديدًا
        Product::where('establishment_id', $est->id)->where('created_at', '>', $today->copy()->subDays(85))->update(['created_at' => $today->copy()->subDays(120)]);
        Carbon::setTestNow($today->copy()->subDays(85)->setTime(8, 0));
        try {
            foreach ($need as $id => $total) {
                $have = (float) DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $id])->value('quantity');
                $topUp = ceil($total + $total / 84 * (isset($fastRaw[$id]) ? 4 : 40) - $have);
                if ($topUp > 0 && $items[$id]->isStocked()) {
                    $stock->move($loc, $items[$id], $topUp, 'manual_fill', null, $owner, (float) $items[$id]->cost);
                }
            }
            $sales = app(SaleService::class);
            foreach ($plan as $d => $lines) {
                foreach (array_chunk($lines, 4) as $n => $chunk) {
                    Carbon::setTestNow($today->copy()->subDays($d)->setTime(9 + $n * 3, 15 + $n * 7));
                    $total = round(array_sum(array_column($sales->priceLines($est, $chunk, $register->branch_id), 'line_total')), 2);
                    $sales->create($register, ['items' => $chunk, 'payments' => [['method' => 'cash', 'amount' => $total]]], $owner);
                }
            }
        } finally {
            Carbon::setTestNow();
        }
        // دفعة من أول صنف سريع في السوبرماركت تنتهي بعد 9 أيام، فتظهر «صلاحية قريبة» وتُصرف أولًا
        if ($key === 'supermarket' && ($p = $products->where('type', 'stock')->first())) {
            $qty = min(6, (float) DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $p->id])->value('quantity'));
            if ($qty > 0) {
                $p->update(['track_batches' => true]);
                DB::table('stock_batches')->insertOrIgnore(['product_id' => $p->id, 'location_id' => $loc, 'batch_no' => 'L'.now()->format('ymd'), 'quantity' => $qty,
                    'expires_on' => now()->addDays(9)->toDateString(), 'received_on' => now()->subDays(20)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['demo_turnover' => true])])->save();

        return true;
    }

    /**
     * الأصناف السريعة عند حد طلبها المحسوب فعلًا (مدة التوريد المقيسة من أوامر الحساب نفسه، لا الافتراضية)،
     * فيظهر «اطلب السريعة التي بلغت حدها» في أي بيئة. مرة واحدة لكل حساب.
     */
    private function atReorderPoint(Establishment $est, string $key): bool
    {
        $settings = (array) $est->settings;
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        $register = CashRegister::where('is_active', true)->where('is_channel', false)->whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->orderBy('id')->first();
        if (empty($settings['demo_turnover']) || ! empty($settings['demo_turnover_rop']) || ! $owner || ! $register) {
            return false;
        }
        $stock = app(StockService::class);
        foreach (\App\Services\StockTurnover::rows($est, collect([$register->location_id])) as $r) {
            $excess = $r['speed'] === 'fast' && $r['rop'] > 0 ? floor($r['stock'] + $r['on_order'] - $r['rop']) : 0;
            if ($excess > 0 && ($p = Product::find($r['product_id']))) {
                $stock->move($register->location_id, $p, -min($excess, $r['stock']), 'adjustment', null, $owner, (float) $p->cost);
            }
        }
        $est->refresh()->forceFill(['settings' => array_merge((array) $est->settings, ['demo_turnover_rop' => true])])->save();

        return true;
    }

    /**
     * النادي الرياضي (TAS-3615): باقات الرجال والنساء ويوم الزيارة، ومشتركون بحالات مختلفة (نشط، ومجمّد، وينتهي قريبًا)،
     * ومدرب شخصي وحصة يوغا على حجز المواعيد، وزيارات اليوم في سجل الدخول.
     */
    private function gym(Establishment $est, User $owner, CashRegister $register, array $customers): void
    {
        $gym = app(GymMemberships::class);
        $plans = [];
        foreach ([
            ['رجال', 'Men', 'male', 'شهري', 'Monthly', 1, 'month', 300, null, 7, 1, 0],
            ['رجال', 'Men', 'male', 'ربع سنوي', 'Quarterly', 3, 'month', 800, null, 15, 2, 0],
            ['رجال', 'Men', 'male', 'سنوي', 'Yearly', 1, 'year', 2400, null, 30, 3, 4],
            ['نساء', 'Women', 'female', 'شهري', 'Monthly', 1, 'month', 280, null, 7, 1, 0],
            ['نساء', 'Women', 'female', 'سنوي', 'Yearly', 1, 'year', 2200, null, 30, 3, 4],
            [null, null, 'any', 'زيارة يوم واحد', 'Day pass', 1, 'day', 50, 1, 0, 0, 0],
            [null, null, 'any', '10 زيارات', '10 visits', 2, 'month', 350, 10, 0, 0, 0],
        ] as $i => [$cat, $catEn, $gender, $name, $en, $period, $unit, $price, $visits, $fd, $ft, $pt]) {
            $plan = GymPlan::create(['establishment_id' => $est->id, 'category' => $cat, 'category_en' => $catEn, 'gender' => $gender, 'name' => $name, 'name_en' => $en,
                'period' => $period, 'period_unit' => $unit, 'price' => $price, 'visits' => $visits, 'freeze_days' => $fd, 'freeze_times' => $ft, 'pt_sessions' => $pt, 'sort' => $i]);
            // تفاصيل الباقة (TAS-3621): الشهرية للصالة واللياقة والحصص، والأطول بخدمات مجانية، ويوم الزيارة من 16 سنة
            $plan->update(match (true) {
                $unit === 'year' => ['perks' => ['inbody' => 4, 'diet' => 1, 'assessment' => 2, 'guest' => 2]],
                $period === 3 => ['perks' => ['inbody' => 1, 'assessment' => 1]],
                $unit === 'month' && $visits === null => ['facilities' => ['gym', 'cardio', 'classes']],
                $unit === 'day' => ['min_age' => 16, 'facilities' => ['gym', 'cardio']],
                default => [],
            });
            $gym->syncProduct($plan);
            $plans[] = $plan->refresh();
        }
        // المشتركون: بيع من نقطة البيع بفاتورة، ثم حالات للعرض
        $sales = app(SaleService::class);
        foreach ([[0, 2], [1, 3], [2, 1], [3, 4], [4, 6]] as [$c, $pl]) { // سارة في باقة النساء
            $plan = $plans[$pl];
            $sales->create($register, ['party_id' => $customers[$c]->id, 'items' => [['product_id' => $plan->product_id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount' => (float) $plan->price]]], $owner);
        }
        $ms = GymMembership::where('establishment_id', $est->id)->orderBy('id')->get();
        $gym->freeze($ms[2], GymMemberships::today()->toDateString(), 5, $owner, 'staff', __('سفر'));
        // تأريخ عضوية تجريبية يحدّث سجل اشتراكها أيضًا، فيتسق تاريخ النهاية في الملف والسجل
        $backdate = function (GymMembership $m, $start, $end) {
            $m->update(['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()]);
            $m->logs()->where('action', 'created')->update(['ends_after' => $end->toDateString(), 'created_at' => $start->copy()->setTime(9, 0)]);
        };
        $backdate($ms[1], GymMemberships::today()->subDays(26), GymMemberships::today()->addDays(4));
        foreach ([$ms[0], $ms[1], $ms[3]] as $m) {
            $gym->checkin($est, $m->number, $register->branch_id, $owner);
        }
        $gym->checkin($est, '1234567890', $register->branch_id, $owner);

        // تاريخ للتقارير: تجديد بعد الانتهاء، ومشتركة لم تجدد، ومشترك منقطع، وحضور آخر 30 يومًا بساعات متفاوتة
        $today = GymMemberships::today();
        $tz = config('app.timezone');
        foreach ([[$ms[0], 60], [$ms[3], 45]] as [$m, $ago]) {
            $start = $today->subDays($ago);
            $backdate($m, $start, $m->plan->endFrom($start));
        }
        [$majed, $reem, $turki] = collect([['ماجد الحربي', '0555100301'], ['ريم القحطاني', '0555100302'], ['تركي الدوسري', '0555100303']])
            ->map(fn ($p) => Party::create(['establishment_id' => $est->id, 'name' => $p[0], 'phone' => $p[1], 'is_customer' => true]))->all();
        $note = ['note' => __('منقول من النظام السابق')];
        $late = $gym->subscribe($plans[0], $majed, ['starts_on' => $today->subDays(40)->toDateString()] + $note, $owner);
        $gym->extend($late, $plans[0], $owner);
        $gym->subscribe($plans[3], $reem, ['starts_on' => $today->subDays(36)->toDateString()] + $note, $owner);
        $gym->subscribe($plans[0], $turki, ['starts_on' => $today->subDays(22)->toDateString()] + $note, $owner);
        $hours = [6, 7, 17, 18, 18, 19, 19, 20, 20, 21, 22];
        foreach ([$ms[0], $ms[1], $ms[3], $late->refresh()] as $k => $m) {
            $n = 0;
            for ($d = 29; $d >= 1; $d--) {
                $day = $today->subDays($d);
                $since = $m->is($late) ? $today->subDays(40) : $m->starts_on; // التمديد بعد الانتهاء يبدأ العضوية من اليوم
                if ($day->lt($since) || ($d * ($k + 2) + $k) % 7 < 2 || ($m->is($late) && $d < 11)) {
                    continue;
                }
                $at = $day->setTime($hours[($d * 7 + $k * 3) % count($hours)], ($d * 13 + $k * 7) % 60);
                GymCheckin::create(['establishment_id' => $est->id, 'gym_membership_id' => $m->id, 'party_id' => $m->party_id, 'branch_id' => $register->branch_id,
                    'allowed' => true, 'counted' => true, 'method' => 'scan', 'user_id' => $owner->id, 'created_at' => $at->timezone($tz)]);
                $n++;
            }
            $m->increment('visits_used', $n);
        }

        // المدرب والحصة على حجز المواعيد
        if (! Addons::on($est, 'appointments')) {
            return;
        }
        $providers = [];
        $hours = collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => [['06:00', '23:00']]])->all();
        $pt = BookableService::create(['establishment_id' => $est->id, 'name' => 'تدريب شخصي', 'name_en' => 'Personal training', 'duration' => 60, 'price' => 150,
            'modes' => 'in_person', 'prepay' => 'none', 'gym_cover' => 'pt', 'is_active' => true]);
        $yoga = BookableService::create(['establishment_id' => $est->id, 'name' => 'حصة يوغا', 'name_en' => 'Yoga class', 'duration' => 60, 'price' => 40,
            'modes' => 'in_person', 'prepay' => 'none', 'gym_cover' => 'members', 'is_active' => true]);
        foreach ([['الكابتن فهد', 'Coach Fahad', 'مدرب شخصي', 1, $pt], ['قاعة اليوغا', 'Yoga studio', 'حصص جماعية', 12, $yoga]] as [$n, $ne, $t, $cap, $svc]) {
            $prov = AppointmentProvider::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'name' => $n, 'name_en' => $ne, 'title' => $t,
                'capacity' => $cap, 'gap' => 0, 'modes' => 'in_person', 'hours' => $hours, 'is_active' => true]);
            $prov->services()->sync([$svc->id]);
            $providers[] = [$prov, $svc];
        }
        // مواعيد سابقة: تدريب شخصي من جلسات الباقة السنوية، وحصص يوغا للمشتركات
        foreach ([[0, $ms[0], 10, 'arrived'], [0, $ms[0], 6, 'arrived'], [0, $ms[0], 3, 'no_show'], [1, $ms[3], 9, 'arrived'], [1, $ms[3], 2, 'arrived'], [1, $ms[1], 2, 'arrived']] as [$i, $m, $ago, $status]) {
            [$prov, $svc] = $providers[$i];
            $at = $today->subDays($ago)->setTime(19, 0);
            Appointment::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'appointment_provider_id' => $prov->id, 'bookable_service_id' => $svc->id,
                'party_id' => $m->party_id, 'gym_membership_id' => $m->id, 'number' => DocumentNumber::next($est->id, null, 'appointment'),
                'customer_name' => $m->party->name, 'customer_phone' => (string) $m->party->phone, 'mode' => 'in_person', 'status' => $status, 'source' => 'staff',
                'starts_at' => $at->timezone($tz), 'ends_at' => $at->addMinutes($svc->duration)->timezone($tz), 'token' => Str::random(43)]);
        }
        $ms[0]->decrement('pt_sessions_left', 3);
    }

    /**
     * الهدايا والورد (TAS-2934): التغليف والإضافات على الباقات والتنسيقات، وصور لخيارات الإضافات من صور الأصناف، ومناسبة الشتاء سارية
     * طوال الموسم (ديسمبر–فبراير) لتظهر في المتجر، ومواعيد التسليم الافتراضية بسعة 5 لكل نافذة.
     */
    private function gifting(Establishment $est): void
    {
        $products = Product::where('establishment_id', $est->id)->whereHas('category', fn ($q) => $q->whereIn('name', ['باقات', 'تنسيقات']))->pluck('id');
        $groups = ModifierGroup::where('establishment_id', $est->id)->pluck('id');
        foreach ($products as $id) {
            Product::find($id)->modifierGroups()->sync($groups);
        }
        $img = fn (int $n) => database_path("data/demo/img/flowers/{$n}.webp");
        foreach (['شوكولاتة' => 6, 'بالون' => 7, 'فاخر بشريطة' => 5] as $name => $n) {
            $option = ModifierOption::whereIn('modifier_group_id', $groups)->where('name', $name)->first();
            if ($option && is_file($img($n))) {
                $option->update(['image' => ProductImage::modifierOptionImage($est->id, $this->file($img($n)))]);
            }
        }
        $s = Gifting::settings($est);
        $s['capacity'] = 5;
        $s['occasions'][] = ['key' => 'winter', 'name' => 'هدايا الشتاء', 'name_en' => 'Winter gifts', 'from' => '12-01', 'to' => '02-28', 'card' => 'floral'];
        $est->update(['settings' => array_merge($est->settings ?? [], ['gifting' => $s])]);
    }

    /**
     * لفين الطبي (TAS-3064): شركتا تأمين بفئات، وثلاثة أطباء على عيادات البداية، وخمسة مرضى (ثلاثة مؤمَّن عليهم)، وزيارات بكل حالاتها:
     * في الانتظار، وفي العيادة بتشخيص، ومكتملة تنتظر الفوترة، ومفوترة بمطالبة على شركة التأمين.
     */
    private function medical(Establishment $est, User $owner, CashRegister $register): void
    {
        $med = app(Medical::class);
        $med->starter($est, $register->branch, 'medical_center');
        $med->starterInsurers($est);
        $plans = [];
        foreach ([['بوبا العربية', 'VIP', 0, null, 1000], ['التعاونية', 'B', 20, 50, 300]] as [$company, $name, $copay, $max, $over]) {
            $c = InsuranceCompany::where('establishment_id', $est->id)->where('name', $company)->firstOrFail();
            $c->update(['payer_code' => 'P-'.(100 + count($plans))]);
            $plans[] = $c->plans()->create(['name' => $name, 'network' => $name, 'copay_percent' => $copay, 'copay_max' => $max, 'approval_over' => $over, 'is_active' => true]);
        }
        $clinics = MedicalClinic::where('establishment_id', $est->id)->orderBy('sort')->get()->keyBy('specialty');
        $hours = array_fill_keys(['0', '1', '2', '3', '4'], [['09:00', '13:00'], ['16:00', '21:00']]);
        $doctors = [];
        foreach ([['د. سلمان القحطاني', 'Dr. Salman Alqahtani', 'internal', 200], ['د. نوف الدوسري', 'Dr. Nouf Aldosari', 'pediatrics', 180], ['د. عمر الشهري', 'Dr. Omar Alshehri', 'dental', 150]] as $i => [$ar, $en, $sp, $fee]) {
            $doctors[] = AppointmentProvider::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'medical_clinic_id' => $clinics[$sp]?->id,
                'name' => $ar, 'name_en' => $en, 'specialty' => $sp, 'title' => Medical::SPECIALTIES[$sp], 'license_no' => '12-R-'.(340 + $i),
                'consult_fee' => $fee, 'followup_fee' => $fee / 2, 'followup_days' => 14, 'hours' => $hours, 'is_active' => true]);
        }
        $patients = [];
        foreach ([['ريم العتيبي', 'female', '1990-05-01', 'O+', 'البنسلين', 'ربو', 0], ['خالد المطيري', 'male', '1984-11-12', 'A+', null, 'سكري النوع الثاني', 1],
            ['جود الحربي', 'female', '2019-03-20', 'B+', null, null, 0], ['فهد السبيعي', 'male', '1978-01-30', 'AB-', 'الأسبرين', 'ضغط الدم', null], ['لمى القرني', 'female', '2001-08-08', 'O-', null, null, null]] as $i => [$name, $g, $birth, $blood, $allergy, $chronic, $plan]) {
            $party = $med->savePatient($est, ['name' => $name, 'phone' => self::NO_PHONE, 'gender' => $g, 'birth_date' => $birth, 'national_id' => '10'.str_pad((string) (crc32($est->id.$name) % 100000000), 8, '0', STR_PAD_LEFT),
                'id_type' => 'national', 'blood_type' => $blood, 'allergies' => $allergy, 'chronic' => $chronic]);
            $policy = $plan === null ? null : $med->savePolicy($party, ['insurance_plan_id' => $plans[$plan]->id, 'member_no' => 'M-'.(7000 + $i), 'expires_on' => now()->addYear()->toDateString(), 'is_active' => true]);
            $patients[] = [$party, $policy];
        }
        $start = fn (int $p, int $d, string $complaint) => $med->startVisit($owner, ['branch_id' => $register->branch_id, 'party_id' => $patients[$p][0]->id,
            'doctor_id' => $doctors[$d]->id, 'policy_id' => $patients[$p][1]?->id, 'complaint' => $complaint]);
        // مفوترة بالتأمين: كشف وتحليل، والشركة تتحمل نصيبها في مطالبة
        $billed = $start(1, 0, 'متابعة السكر وإرهاق');
        $hba1c = Product::where('establishment_id', $est->id)->where('name', 'تحليل السكر التراكمي')->first();
        if ($hba1c) {
            $med->addItem($billed, ['product_id' => $hba1c->id, 'quantity' => 1]);
        }
        $med->saveClinical($med->setStatus($billed, 'in_room'), ['vitals' => ['bp' => '135/85', 'temp' => '36.9'], 'diagnosis' => 'سكري النوع الثاني غير منضبط', 'icd' => [['code' => 'E11.65', 'name' => 'Type 2 diabetes with hyperglycemia']], 'plan' => 'تعديل الجرعة ومراجعة بعد أسبوعين']);
        $med->setStatus($billed, 'done');
        $med->invoice($billed->refresh(), $register->id, ['method' => 'cash'], $owner);
        // مكتملة تنتظر الفوترة، وفي العيادة، وفي الانتظار
        $done = $start(0, 0, 'سعال وحرارة منذ ثلاثة أيام');
        $med->saveClinical($med->setStatus($done, 'in_room'), ['vitals' => ['bp' => '120/80', 'temp' => '38.2'], 'diagnosis' => 'التهاب الجهاز التنفسي العلوي', 'icd' => [['code' => 'J06.9', 'name' => 'Acute URTI']], 'plan' => 'راحة وسوائل']);
        // وصفة الزيارة (TAS-2980): دواء من أصناف المجمع ودواء ليس فيه، وتُصرف من «صرف في نقطة البيع»
        $paracetamol = Product::where('establishment_id', $est->id)->where('name', 'باراسيتامول 500 ملغ')->first();
        $done->drugs()->create(['product_id' => $paracetamol?->id, 'name' => $paracetamol?->name ?? 'باراسيتامول 500 ملغ', 'dose' => 'قرص واحد', 'frequency' => 'كل 8 ساعات', 'days' => 3, 'quantity' => 1]);
        $done->drugs()->create(['name' => 'أوغمنتين 1 غ', 'dose' => 'قرص واحد', 'frequency' => 'مرتين يوميًا', 'days' => 7, 'quantity' => 1, 'note' => 'بعد الأكل']);
        $med->setStatus($done, 'done');
        $med->setStatus($start(2, 1, 'حرارة وسيلان أنف'), 'in_room');
        $start(3, 2, 'ألم في الضرس');
        $start(4, 0, 'فحص دوري');
    }

    /** المعدات للإيجار: كل صنف بطاقة إيجار بكمية وأسعار يومية وأسبوعية وتأمين */
    private function rentals(array $products): void
    {
        // قبل TAS-3019 المعدة سجل مستقل لا بطاقة صنف: تُنشأ من بيانات الصنف، ويُخفى الصنف من البيع والمتجر
        $cards = class_exists(RentalCatalog::class) && Schema::hasColumn('rental_items', 'card_product_id');
        foreach ($products as $i => $product) {
            $day = (float) $product->price;
            if (! $cards) {
                $item = RentalItem::create(['establishment_id' => $product->establishment_id, 'name' => $product->name, 'name_en' => $product->name_en, 'category' => $product->category?->name,
                    'tracking' => 'quantity', 'quantity' => 4 + $i % 5 * 10, 'rate_day' => $day, 'rate_week' => round($day * 5), 'deposit' => round($day * 2), 'replacement_value' => round($day * 12), 'is_active' => true]);
                app(Rentals::class)->productFor($item);
                $product->update(['is_active' => false]);

                continue;
            }
            app(RentalCatalog::class)->fromProduct(Request::create('/', 'POST', ['rental_form' => 1, 'rental' => 'rent', 'rental_tracking' => 'quantity', 'rental_quantity' => 4 + $i % 5 * 10,
                'rental_rate_day' => $day, 'rental_rate_week' => round($day * 5), 'rental_deposit' => round($day * 2), 'rental_replacement_value' => round($day * 12)]), $product->load('category'));
        }
    }

    /** مصدر صور السيارات الحقيقية وترخيصها (طلب حسن 04/12: سيارة حقيقية لا رسم) */
    public const CAR_CREDITS = 'الصور حقيقية من ويكيميديا كومنز: الكامري الزرقاء Elise240SX، والبيضاء AIMHO\'S REBELLION 8490s، والمقصورة オーバードライブ83 (CC BY-SA 4.0) وTTTNIS (CC0)، '
        .'والبانوراما الداخلية لسيارة تويوتا يارس من Greg Zaal / Poly Haven (CC0).';

    public const CAR25_CREDITS = 'الصور حقيقية لسيارة واحدة في معرض تويوتا، التقطها Captainmorlypogi1959 ونشرها في ويكيميديا كومنز (CC BY-SA 4.0). '
        .'لقطات الدوران مفصولة عن خلفية المعرض، والجانب الأيمن صورة معكوسة للجانب الأيسر لأنه لم يُصوَّر.';

    /**
     * معرض السيارات: تويوتا كامري XSE 2023 جديدة بصور حقيقية من أربع زوايا ومقصورة ومحرك، ومعاينة 360° داخلية (بانوراما حقيقية لمقصورة تويوتا)،
     * وكامري 2021 مستعملة بصور حقيقية وتقرير فحص، وكامري هايبرد 2025 بدوران خارجي 360° من ثماني لقطات حقيقية حول سيارة واحدة.
     */
    private function vehicles(int $estId): array
    {
        $dir = database_path('data/demo/cars/camry');
        $newCat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => 'سيارات جديدة']);
        $usedCat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => 'سيارات مستعملة']);
        ProductImage::storeCategory($newCat, $this->file("{$dir}/fl.webp"));
        ProductImage::storeCategory($usedCat, $this->file("{$dir}/used-front.webp"));
        $toyota = Brand::firstOrCreate(['establishment_id' => $estId, 'name' => 'تويوتا'])->id;
        $mk = fn ($x) => Product::withTemplates()->create(array_replace(['establishment_id' => $estId, 'brand_id' => $toyota, 'vat_rate' => 15,
            'type' => 'service', 'is_active' => true, 'is_sellable' => true], $x));
        $photos = function (Product $car, array $files) {
            foreach (array_keys($files) as $i => $f) {
                $i === 0 ? ProductImage::store($car, $this->file($f)) : ProductImage::addToGallery($car->fresh(), $this->file($f));
            }
            $all = array_column(Vehicles::photos($car->refresh()), 'file');

            return [$all, array_filter(array_combine($all, array_pad(array_values($files), count($all), 'ext')), fn ($c) => $c !== 'ext')];
        };

        $car = $mk(['sku' => 'CAMRY-23', 'category_id' => $newCat->id, 'name' => 'تويوتا كامري XSE 2023', 'name_en' => 'Toyota Camry XSE 2023', 'price' => 139900,
            'description' => 'سيدان رياضية بمحرك 2.5 لتر ودفع رباعي AWD، وجنوط سوداء 19 بوصة، وسقف بانورامي. '.self::CAR_CREDITS]);
        [$all, $cats] = $photos($car, ["{$dir}/fl.webp" => 'ext', "{$dir}/fr.webp" => 'ext', "{$dir}/rl.webp" => 'ext', "{$dir}/rr.webp" => 'ext',
            "{$dir}/int1.webp" => 'int', "{$dir}/int2.webp" => 'int', "{$dir}/eng.webp" => 'eng']);
        $pano = 'product-images/'.$estId.'/'.$car->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($pano, file_get_contents("{$dir}/pano.webp"));
        $car->update(['vehicle' => ['condition' => 'new', 'photos' => $cats, 'view360' => ['spin' => (object) [], 'pano' => ['' => $pano]],
            'values' => ['model' => 'كامري XSE | Camry XSE', 'exterior_color' => 'أزرق', 'year' => 2023, 'body' => 'سيدان', 'fuel' => 'بنزين', 'engine_size' => 2.5, 'cylinders' => 4,
                'horsepower' => 202, 'torque' => 247, 'transmission' => 'أوتوماتيك', 'drive' => 'كلي (AWD)', 'consumption' => 14.5, 'tank' => 60,
                'seats' => 5, 'doors' => 4, 'length' => 4885, 'trunk' => 428, 'rims' => 19, 'upholstery' => 'جلد', 'dealer_warranty' => true, 'warranty' => '3 سنوات أو 100,000 كم | 3 years or 100,000 km'],
            'features' => ['abs', 'airbags_front', 'airbags_side', 'esc', 'hill_start', 'blind_spot', 'lane_assist', 'aeb', 'adaptive_cruise', 'rear_camera', 'parking_sensors', 'tpms',
                'keyless', 'auto_ac', 'dual_zone', 'power_seats', 'cruise', 'steering_controls', 'touchscreen', 'carplay', 'android_auto', 'wireless_charging', 'led_lights', 'panoramic', 'alloy_wheels'],
            'showcase' => ['on' => true, 'tagline' => 'كامري XSE: أناقة رياضية ودفع رباعي', 'intro' => 'محرك 2.5 لتر بقوة 202 حصان، ودفع رباعي، وأنظمة تويوتا للسلامة، ومقصورة جلدية فاخرة.',
                'hero' => $all[0] ?? null, 'sections' => [], 'brochure' => null, 'brochure_name' => null],
        ]]);

        $used = $mk(['sku' => 'CAMRY-21', 'category_id' => $usedCat->id, 'name' => 'تويوتا كامري 2.5 2021', 'name_en' => 'Toyota Camry 2.5 2021', 'price' => 72500,
            'description' => 'كامري مستعملة بحالة ممتازة، مالك واحد، وسجل صيانة كامل لدى الوكيل. '.self::CAR_CREDITS]);
        [$all, $cats] = $photos($used, ["{$dir}/used-front.webp" => 'ext', "{$dir}/used-rear.webp" => 'ext', "{$dir}/used-interior.webp" => 'int']);
        $used->update(['vehicle' => ['condition' => 'used', 'photos' => $cats,
            'values' => ['model' => 'كامري 2.5 | Camry 2.5', 'exterior_color' => 'أبيض', 'year' => 2021, 'body' => 'سيدان', 'fuel' => 'بنزين', 'engine_size' => 2.5, 'cylinders' => 4,
                'horsepower' => 203, 'transmission' => 'أوتوماتيك', 'drive' => 'أمامي (FWD)', 'seats' => 5, 'mileage' => 68400, 'owners' => 1, 'dealer_warranty' => false],
            'features' => ['abs', 'airbags_front', 'esc', 'rear_camera', 'parking_sensors', 'keyless', 'auto_ac', 'cruise', 'touchscreen', 'carplay', 'bluetooth', 'led_lights', 'alloy_wheels'],
            'inspection' => Vehicles::cleanInspection(['on' => true, 'date' => now()->subDays(6)->toDateString(), 'by' => 'فحص المعرض', 'note' => 'السيارة بحالة جيدة جدًا، والفرامل الخلفية تحتاج إلى تبديل الفحمات قريبًا.',
                'items' => ['engine_noise' => ['s' => 'ok'], 'gearbox' => ['s' => 'ok'], 'brakes' => ['s' => 'note', 'n' => 'الفحمات الخلفية 30%'], 'ac' => ['s' => 'ok'], 'tyres' => ['s' => 'note', 'n' => 'تبديل خلال 10,000 كم']],
                'body' => array_merge(array_fill_keys(array_keys(Vehicles::PANELS), ['s' => 'original']), ['rr_door' => ['s' => 'scratch', 'n' => 'خدش 4 سم']]),
            ], $all),
        ]]);

        $dir25 = database_path('data/demo/cars/camry25');
        $hybrid = $mk(['sku' => 'CAMRY-25', 'category_id' => $newCat->id, 'name' => 'تويوتا كامري هايبرد 2025', 'name_en' => 'Toyota Camry Hybrid 2025', 'price' => 154900,
            'description' => 'الجيل الجديد من كامري بمحرك هجين 2.5 لتر، وتصميم أمامي حاد، وجنوط 18 بوصة. '.self::CAR25_CREDITS]);
        [$all] = $photos($hybrid, ["{$dir25}/fr.webp" => 'ext', "{$dir25}/fl.webp" => 'ext', "{$dir25}/side.webp" => 'ext', "{$dir25}/rr.webp" => 'ext', "{$dir25}/rear.webp" => 'ext']);
        $spin = [];
        foreach (glob("{$dir25}/spin/*.webp") as $frame) {
            $spin[] = $path = 'product-images/'.$estId.'/'.$hybrid->id.'-'.Str::lower(Str::random(10)).'.webp';
            Storage::disk('local')->put($path, file_get_contents($frame));
        }
        $hybrid->update(['vehicle' => ['condition' => 'new', 'photos' => [], 'view360' => ['spin' => ['' => $spin], 'pano' => (object) []],
            'values' => ['model' => 'كامري هايبرد | Camry Hybrid', 'exterior_color' => 'أبيض', 'year' => 2025, 'body' => 'سيدان', 'fuel' => 'هجين', 'engine_size' => 2.5, 'cylinders' => 4,
                'horsepower' => 225, 'transmission' => 'أوتوماتيك', 'drive' => 'أمامي (FWD)', 'consumption' => 22.4, 'tank' => 50,
                'seats' => 5, 'doors' => 4, 'length' => 4915, 'rims' => 18, 'upholstery' => 'جلد', 'dealer_warranty' => true, 'warranty' => '5 سنوات أو 100,000 كم | 5 years or 100,000 km'],
            'features' => ['abs', 'airbags_front', 'airbags_side', 'esc', 'blind_spot', 'lane_assist', 'aeb', 'adaptive_cruise', 'rear_camera', 'parking_sensors', 'tpms',
                'keyless', 'auto_ac', 'dual_zone', 'power_seats', 'touchscreen', 'carplay', 'android_auto', 'wireless_charging', 'led_lights', 'alloy_wheels'],
            'showcase' => ['on' => true, 'tagline' => 'كامري هايبرد 2025 من كل الزوايا', 'intro' => 'محرك هجين بقوة 225 حصانًا واستهلاك اقتصادي، وتصميم الجيل الجديد. اسحب الصورة لتدور حول السيارة.',
                'hero' => $all[0] ?? null, 'sections' => [], 'brochure' => null, 'brochure_name' => null],
        ]]);

        return [$car->refresh(), $used->refresh(), $hybrid->refresh()];
    }

    /** ألوان المعرض (TAS-3174): أزرق ليلي وأحمر سباق للوحة التحكم والمتجر (المتجر يرث لوحة التحكم) */
    public const SHOWROOM_THEME = ['font' => 'cairo', 'css' => '',
        'light' => ['primary' => '#0b2545', 'secondary' => '#c8102e', 'background' => '#f3f5f9', 'surface' => '#ffffff', 'sidebar' => '#0b2545'],
        'dark' => ['primary' => '#8fb8ff', 'secondary' => '#ff5d73', 'background' => '#060b14', 'surface' => '#0e1726', 'sidebar' => '#0a1220']];

    /**
     * استكمال المعرض (TAS-3174): أسطول بكل الأنواع (database/data/demo/cars/fleet.php) بأرقام هيكل في المخزون، وتصنيفات بالنوع،
     * وبيع سيارتين، وطلبات تجربة وتمويل وعروض أسعار، وألوان المعرض. كل جزء يُنشأ مرة واحدة فقط.
     *
     * @return bool هل أُضيف شيء
     */
    public function showroom(User $owner): bool
    {
        $est = $owner->establishment;
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->firstOrFail();
        $added = false;
        if (! Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'FLEET-ELANTRA')->exists()) {
            $cars = $this->fleet($est->id, $register, $owner);
            $this->carSales($register, $owner, $cars);
            $added = true;
        }
        if (! VehicleLead::where('establishment_id', $est->id)->exists()) {
            $this->leads($est->id);
            $added = true;
        }
        if (! Quotation::where('establishment_id', $est->id)->exists()) {
            $this->quotations($register, $owner);
            $added = true;
        }
        $store = OnlineStore::where('establishment_id', $est->id)->first();
        if ($store && empty($store->design['intro']['image'])) {
            $this->storefront($store);
            $added = true;
        }
        // ألوان المعرض، ولا تظهر خطوات «ابدأ هنا» لزائر المعاينة
        if (empty($est->settings['theme']) || empty($est->settings['onboarding']['hidden'])) {
            $s = $est->settings ?? [];
            $s['theme'] ??= self::SHOWROOM_THEME;
            $s['onboarding'] = array_replace((array) ($s['onboarding'] ?? []), ['hidden' => true]);
            $est->update(['settings' => $s]);
            $added = true;
        }

        $pages = $this->showroomPages($est->refresh());
        $added = $this->carColors($est->id) || $added;
        // أسماء أقسام المعرض بالإنجليزية (TAS-3952)، لما ليس له اسم فقط
        foreach (self::CAR_CATEGORIES_EN as $ar => $en) {
            $added = Category::where('establishment_id', $est->id)->where('name', $ar)->where(fn ($q) => $q->whereNull('name_en')->orWhere('name_en', ''))->update(['name_en' => $en]) > 0 || $added;
        }

        return $this->hideUnreal($est->refresh()) || $added || $pages;
    }

    public const CAR_CATEGORIES_EN = ['سيارات جديدة' => 'New cars', 'سيارات مستعملة' => 'Used cars', 'إكسسوارات وخدمات' => 'Accessories and services', 'سيدان' => 'Sedans',
        'دفع رباعي' => '4x4 and SUVs', 'بيك أب' => 'Pickups', 'فاخرة' => 'Luxury', 'كهربائية' => 'Electric', 'رياضية' => 'Sports', 'عائلية' => 'Family', 'تجارية' => 'Commercial'];

    /** اللون الخارجي لسيارات المعرض التجريبي الموجود (TAS-3952: فلتر اللون)، لمن ليس له لون فقط */
    private function carColors(int $estId): bool
    {
        $colors = ['CAMRY-23' => 'أزرق', 'CAMRY-21' => 'أبيض', 'CAMRY-25' => 'أبيض']
            + collect(require database_path('data/demo/cars/fleet.php'))->mapWithKeys(fn ($c) => [$c['sku'] => $c['values']['exterior_color'] ?? null])->filter()->all();
        $n = 0;
        foreach (Product::withTemplates()->where('establishment_id', $estId)->whereIn('sku', array_keys($colors))->whereNotNull('vehicle')->get() as $car) {
            $v = $car->vehicle;
            if (empty($v['values']['exterior_color'])) {
                $v['values']['exterior_color'] = $colors[$car->sku];
                $car->update(['vehicle' => $v]);
                $n++;
            }
        }

        return $n > 0;
    }

    /**
     * لا يظهر في المعرض التجريبي شيء غير حقيقي (طلب حسن): كل أرقام التواصل 0000000000، ولا رقم ضريبي ولا سجل تجاري ولا واتساب،
     * ولا أسماء بنوك أو جهات عمل حقيقية في الطلبات، ولا وعد «ضمان الوكيل». يُطبّق على الحساب الموجود أيضًا.
     *
     * @return bool هل تغيّر شيء
     */
    public function hideUnreal(Establishment $est): bool
    {
        $phone = self::NO_PHONE;
        $other = fn ($q) => $q->whereNull('phone')->orWhere('phone', '!=', $phone);
        $n = User::where('establishment_id', $est->id)->where($other)->update(['phone' => $phone])
            + Party::where('establishment_id', $est->id)->where($other)->update(['phone' => $phone])
            + Branch::where('establishment_id', $est->id)->where(fn ($q) => $q->where($other)->orWhereNotNull('whatsapp'))->update(['phone' => $phone, 'whatsapp' => null])
            + VehicleLead::where('establishment_id', $est->id)->where('phone', '!=', $phone)->update(['phone' => $phone])
            + Quotation::where('establishment_id', $est->id)->whereNotNull('buyer_phone')->where('buyer_phone', '!=', $phone)->update(['buyer_phone' => $phone]);
        if ($est->vat_number || $est->cr_number) {
            $est->update(['vat_number' => null, 'cr_number' => null]);
            $n++;
        }
        // الرقم الضريبي مخفي لأنه غير حقيقي، لكن المعرض يبقى مسجلًا في الضريبة: أسعار شاملة وتفصيل السعر قبل الضريبة (TAS-3952)
        if (empty($est->settings['preview_vat'])) {
            $est->update(['settings' => ['preview_vat' => true] + ($est->settings ?? [])]);
            $n++;
        }
        // حاسبة التمويل: جهات التمويل الافتراضية بنوك حقيقية بنسب تقديرية، فتُستبدل في المعاينة بأسماء عامة
        if (! isset($est->settings['vehicles']['finance']['providers'])) {
            $s = $est->settings ?? [];
            $s['vehicles']['finance']['providers'] = [['name' => 'تمويل بنكي', 'rate' => 3.75, 'min_down' => 0, 'max_term' => 60], ['name' => 'تمويل تأجيري', 'rate' => 3.95, 'min_down' => 10, 'max_term' => 60]];
            $est->update(['settings' => $s]);
            $n++;
        }
        $generic = ['تمويل الراجحي' => 'تمويل بنكي', 'تمويل الأهلي' => 'تمويل تأجيري', 'أرامكو السعودية' => 'قطاع خاص', 'وزارة التعليم' => 'قطاع حكومي'];
        foreach (VehicleLead::where('establishment_id', $est->id)->whereNotNull('details')->get() as $lead) {
            $d = $lead->details;
            foreach (['provider', 'employer'] as $k) {
                $d[$k] = isset($d[$k]) ? ($generic[$d[$k]] ?? $d[$k]) : null;
            }
            if (array_filter($d, fn ($v) => $v !== null) != array_filter($lead->details, fn ($v) => $v !== null)) {
                $lead->update(['details' => $d]);
                $n++;
            }
        }
        foreach (Product::withTemplates()->where('establishment_id', $est->id)->where('description', 'like', '%ضمان الوكيل%')->get() as $car) {
            $v = $car->vehicle;
            if (isset($v['showcase']['intro'])) {
                $v['showcase']['intro'] = str_replace('، وضمان الوكيل.', '.', $v['showcase']['intro']);
            }
            $car->update(['description' => str_replace('، وضمان الوكيل.', '.', $car->description), 'vehicle' => $v]);
            $n++;
        }
        $store = OnlineStore::where('establishment_id', $est->id)->first();
        if ($store) {
            $design = (array) $store->design;
            $footer = (array) ($design['footer'] ?? []);
            $perks = array_values(array_filter((array) ($design['perks']['items'] ?? []), fn ($p) => ($p['text'] ?? '') !== 'ضمان الوكيل'));
            if ($store->phone !== $phone || ($footer['contact']['phone'] ?? null) !== $phone || ! empty($footer['contact']['whatsapp']) || empty($footer['saved'])
                || count($perks) !== count((array) ($design['perks']['items'] ?? []))) {
                // التذييل «محفوظ» حتى لا يعود الواتساب افتراضيًا إلى رقم المتجر
                $design['footer'] = array_replace($footer, ['saved' => true, 'whatsapp_float' => false,
                    'contact' => array_replace((array) ($footer['contact'] ?? []), ['phone' => $phone, 'whatsapp' => null])]);
                if (isset($design['perks'])) {
                    $design['perks']['items'] = $perks;
                }
                $store->update(['phone' => $phone, 'design' => $design]);
                $n++;
            }
        }

        return $n > 0;
    }

    /** واجهة متجر المعرض: صورة رئيسية حقيقية بعنوانه، وعبارات التمويل والضمان بدل عبارات الاستلام، وسيارات مختارة قبل الكل */
    private function storefront(OnlineStore $store): void
    {
        $hero = 'store-banners/'.$store->establishment_id.'/'.Str::lower(Str::random(16)).'.webp'; // اسم الملف كما يقبله مسار store.banner
        Storage::disk('local')->put($hero, file_get_contents(database_path('data/demo/cars/fleet/lx600/1.webp')));
        $featured = Product::withTemplates()->where('establishment_id', $store->establishment_id)
            ->whereIn('sku', ['FLEET-LX600', 'FLEET-LUCID', 'FLEET-LC300', 'FLEET-MUSTANG', 'FLEET-S500-22', 'FLEET-MODELY', 'FLEET-CARNIVAL', 'FLEET-HILUX'])->pluck('id')->all();
        $section = fn ($key, $on, $title = null, $en = null) => array_filter(['key' => $key, 'on' => $on, 'title' => $title, 'title_en' => $en], fn ($v) => $v !== null);
        $store->update(['design' => array_replace((array) $store->design, [
            'intro' => ['show' => 'always', 'image' => $hero, 'title' => 'سيارتك القادمة في معرض الريادة', 'title_en' => 'Your next car at Al Riyada Motors',
                'text' => 'سيدان ودفع رباعي وفاخرة وكهربائية ورياضية وعائلية وتجارية، جديدة ومستعملة مفحوصة، بتمويل حتى 60 شهرًا.',
                'text_en' => 'Sedans, SUVs, luxury, electric, sports, family and commercial — new and inspected used, with financing up to 60 months.',
                'cta' => 'تصفّح السيارات', 'cta_en' => 'Browse cars', 'height' => 'lg', 'title_size' => 'lg', 'overlay' => 50, 'valign' => 'end'],
            'perks' => ['auto' => array_fill_keys(array_keys(StoreLook::PERKS), false), 'items' => [
                ['text' => 'تمويل حتى 60 شهرًا', 'text_en' => 'Financing up to 60 months'],
                ['text' => 'فحص شامل للمستعملة', 'text_en' => 'Full inspection for used cars'], ['text' => 'تجربة قيادة بموعد', 'text_en' => 'Book a test drive']]],
            'featured' => $featured,
            'sections' => [$section('announcement', false), $section('banners', true), $section('promos', true), $section('categories', true, 'تسوّق حسب النوع', 'Shop by type'),
                $section('featured', true, 'سيارات مختارة', 'Featured cars'), $section('new', true, 'وصلت حديثًا', 'Just arrived'), $section('best', false), $section('all', true, 'كل السيارات والخدمات', 'All cars and services'), $section('payments', false)],
        ])]);
    }

    /** @return array<string, Product> السيارات بمفاتيحها */
    private function fleet(int $estId, CashRegister $register, User $owner): array
    {
        $dir = database_path('data/demo/cars/fleet');
        $credits = json_decode(file_get_contents("{$dir}/CREDITS.json"), true); // المصوّر والترخيص لكل صورة، ويُذكران في الوصف كما يشترط الترخيص
        $out = [];
        $n = 0;
        foreach (require database_path('data/demo/cars/fleet.php') as $key => $c) {
            $cat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => $c['cat']]);
            if (! $cat->image_path) {
                ProductImage::storeCategory($cat, $this->file("{$dir}/{$key}/1.webp"));
            }
            $car = Product::withTemplates()->create(['establishment_id' => $estId, 'category_id' => $cat->id, 'brand_id' => Brand::firstOrCreate(['establishment_id' => $estId, 'name' => $c['brand']])->id,
                'sku' => $c['sku'], 'name' => $c['name'], 'name_en' => $c['name_en'], 'description' => $c['description'].' الصور حقيقية من ويكيميديا كومنز: '.implode('، ', array_unique(array_map(fn ($x) => $x['author'].' ('.$x['license'].')', $credits[$key]))).'.',
                'type' => 'stock', 'track_serials' => true, 'price' => $c['price'], 'cost' => $c['cost'], 'vat_rate' => 15, 'is_active' => true, 'is_sellable' => true]);
            foreach (array_keys($c['photos']) as $i => $f) {
                $i === 0 ? ProductImage::store($car, $this->file("{$dir}/{$key}/{$f}")) : ProductImage::addToGallery($car->fresh(), $this->file("{$dir}/{$key}/{$f}"));
            }
            $files = array_column(Vehicles::photos($car->refresh()), 'file');
            $cats = array_filter(array_combine($files, array_pad(array_values($c['photos']), count($files), 'ext')), fn ($t) => $t !== 'ext');
            $vehicle = ['condition' => $c['condition'], 'photos' => $cats, 'values' => $c['values'], 'features' => $c['features'],
                'showcase' => ['on' => true, 'tagline' => $c['tagline'], 'intro' => $c['description'], 'hero' => $files[0] ?? null, 'sections' => [], 'brochure' => null, 'brochure_name' => null]];
            if (isset($c['inspection'])) {
                $vehicle['inspection'] = Vehicles::cleanInspection(['on' => true, 'date' => now()->subDays(4)->toDateString(), 'by' => 'فحص المعرض', 'note' => $c['inspection']['note'],
                    'items' => array_replace(array_fill_keys(['engine_noise', 'gearbox', 'brakes', 'ac', 'electric', 'tyres'], ['s' => 'ok']), $c['inspection']['items']),
                    'body' => array_merge(array_fill_keys(array_keys(Vehicles::PANELS), ['s' => 'original']), $c['inspection']['panels'])], $files);
            }
            $car->update(['vehicle' => $vehicle]);
            // أرقام الهيكل: 17 خانة ثابتة لكل سيارة (البادئة من الشركة الصانعة)، وأيام متفاوتة في المخزون
            $vins = array_map(fn ($u) => $c['vin'].str_pad((string) (100000 + crc32($c['sku'].$u) % 900000), 6, '0', STR_PAD_LEFT), range(1, $c['units']));
            app(StockService::class)->move($register->location_id, $car, count($vins), 'manual_fill', null, $owner, (float) $c['cost'], false, ['serials' => $vins]);
            SerialNumber::where('product_id', $car->id)->get()->each(fn ($s, $i) => $s->update(['received_on' => now()->subDays(6 + ($n * 11 + $i * 23) % 80)->toDateString()]));
            $out[$key] = $car->refresh();
            $n++;
        }
        // الكامري الجديدتان تحت «سيدان»، ولا يبقى تصنيف «سيارات جديدة» فارغًا
        $sedan = Category::where(['establishment_id' => $estId, 'name' => 'سيدان'])->first();
        Product::withTemplates()->where('establishment_id', $estId)->whereIn('sku', ['CAMRY-23', 'CAMRY-25'])->update(['category_id' => $sedan->id]);
        Category::where(['establishment_id' => $estId, 'name' => 'سيارات جديدة'])->whereDoesntHave('products')->delete();
        foreach (['سيدان', 'دفع رباعي', 'فاخرة', 'كهربائية', 'رياضية', 'عائلية', 'بيك أب', 'تجارية', 'سيارات مستعملة', 'إكسسوارات وخدمات'] as $i => $name) {
            Category::where(['establishment_id' => $estId, 'name' => $name])->update(['sort' => $i + 1]);
        }

        return $out;
    }

    /** سيارتان مبيعتان لعميلين نقدًا، لتظهر مبيعات المعرض في لوحة التحكم والتقارير */
    private function carSales(CashRegister $register, User $owner, array $cars): void
    {
        $customers = Party::where('establishment_id', $register->branch->establishment_id)->where('is_customer', true)->orderBy('id')->get();
        $sales = app(SaleService::class);
        foreach (['elantra', 'hilux'] as $i => $key) {
            $items = [['product_id' => $cars[$key]->id, 'quantity' => 1]];
            $total = round(array_sum(array_column($sales->priceLines($register->branch->establishment, $items, $register->branch_id), 'line_total')), 2);
            $sales->create($register, ['party_id' => $customers[$i]->id ?? null, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => $total]]], $owner);
        }
    }

    /**
     * صفحات المعرض (TAS-3952): ملاحظة السعر، والدفعة الأخيرة، وحجز موعد الصيانة مفعّلة في المعاينة،
     * وطلبات شراء (فرد نقدًا، وشركة بعدة سيارات بالتمويل) وموعد صيانة. يُطبّق على الحساب الموجود أيضًا.
     */
    /** ماركات المعرض التجريبي: الاسم الإنجليزي، والنبذة بلغتين */
    private const SHOWROOM_BRANDS = [
        'تويوتا' => ['Toyota', 'الأكثر انتشارًا في المملكة بموثوقيتها وقيمتها عند إعادة البيع، من السيدان إلى الدفع الرباعي والنقل.', 'The most popular make in Saudi Arabia for its reliability and resale value, from sedans to 4x4s and commercial vehicles.'],
        'لكزس' => ['Lexus', 'الفخامة اليابانية من تويوتا: مقصورة هادئة، وجودة تصنيع عالية، ومحركات هجينة.', 'Japanese luxury from Toyota: a quiet cabin, high build quality and hybrid engines.'],
        'هيونداي' => ['Hyundai', 'سيارات عملية بتجهيزات غنية وضمان طويل وسعر مناسب للعائلة.', 'Practical cars with rich equipment, a long warranty and a family-friendly price.'],
        'كيا' => ['Kia', 'تصميم عصري وتجهيزات كاملة، وخيارات عائلية من السيدان إلى الفان.', 'Modern design and full equipment, with family choices from sedans to vans.'],
        'نيسان' => ['Nissan', 'قوة على الطرق الصحراوية، من الباترول إلى السيدان الاقتصادية.', 'Strength on desert roads, from the Patrol to economical sedans.'],
        'فورد' => ['Ford', 'أداء أمريكي، من موستنج الرياضية إلى سيارات العمل.', 'American performance, from the sporty Mustang to work vehicles.'],
        'مرسيدس-بنز' => ['Mercedes-Benz', 'الفخامة الألمانية بتقنيات الأمان والراحة الأحدث.', 'German luxury with the latest safety and comfort technology.'],
        'تسلا' => ['Tesla', 'سيارات كهربائية بالكامل بتحديثات عبر الإنترنت وشحن سريع.', 'Fully electric cars with over-the-air updates and fast charging.'],
        'لوسيد' => ['Lucid', 'سيارات كهربائية فاخرة بمدى قيادة طويل، ولها مصنع في المملكة.', 'Luxury electric cars with a long driving range, with a factory in Saudi Arabia.'],
        'إيسوزو' => ['Isuzu', 'شاحنات خفيفة ومتوسطة للتوزيع والنقل، معروفة بقلة الأعطال وتوفير الوقود.', 'Light and medium trucks for distribution and transport, known for few breakdowns and fuel economy.'],
    ];

    public function showroomPages(Establishment $est): bool
    {
        $changed = false;
        $s = $est->settings ?? [];
        if (! isset($s['vehicles']['sale'])) {
            $s['vehicles']['sale'] = ['mode' => 'request', 'note' => 'الأسعار شاملة ضريبة القيمة المضافة، ولا تشمل اللوحات والتأمين. يُثبّت السعر بعد دفع العربون.',
                'note_en' => 'Prices include VAT and exclude plates and insurance. The price is fixed once the deposit is paid.', 'service' => true];
            $s['vehicles']['finance']['balloon'] ??= 30;
            $s['vehicles']['finance']['dbr'] ??= 33;
            $est->update(['settings' => $s]);
            $changed = true;
        }
        // مزايا عروض التمويل تظهر في بطاقاتها بصفحة الحاسبة (TAS-3952)
        $perks = ['تمويل بنكي' => ['Bank finance', ['موافقة مبدئية خلال 24 ساعة', 'تأمين شامل للسنة الأولى', 'لموظفي القطاعين الحكومي والخاص'], ['Initial approval within 24 hours', 'Comprehensive insurance for the first year', 'For public and private sector employees']],
            'تمويل تأجيري' => ['Lease finance', ['دفعة أخيرة حتى 30% لأقساط أقل', 'صيانة دورية في المعرض لسنتين', 'تملّك السيارة في نهاية العقد'], ['Balloon payment up to 30% for lower installments', 'Scheduled service at the showroom for two years', 'Own the car at the end of the contract']]];
        $s = $est->settings ?? [];
        $providers = (array) ($s['vehicles']['finance']['providers'] ?? []);
        foreach ($providers as $i => $p) {
            if (empty($p['perks']) && isset($perks[$p['name'] ?? ''])) {
                [$providers[$i]['name_en'], $providers[$i]['perks'], $providers[$i]['perks_en']] = $perks[$p['name']];
            }
        }
        if ($providers !== (array) ($s['vehicles']['finance']['providers'] ?? [])) {
            $s['vehicles']['finance']['providers'] = $providers;
            $est->update(['settings' => $s]);
            $changed = true;
        }
        // نبذة كل ماركة تظهر أعلى سياراتها في المتجر (TAS-3952)
        foreach (self::SHOWROOM_BRANDS as $name => [$nameEn, $ar, $en]) {
            $changed = Brand::where(['establishment_id' => $est->id, 'name' => $name])->whereNull('description')->update(['name_en' => $nameEn, 'description' => $ar, 'description_en' => $en]) > 0 || $changed;
        }
        if (! VehicleLead::where('establishment_id', $est->id)->whereIn('kind', ['purchase', 'service'])->exists()) {
            $store = OnlineStore::where('establishment_id', $est->id)->first();
            $cars = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'like', 'FLEET-%')->get()->keyBy('sku');
            $item = fn ($sku, $qty) => isset($cars[$sku]) ? ['product_id' => $cars[$sku]->id, 'name' => $cars[$sku]->name, 'qty' => $qty, 'price' => (float) $cars[$sku]->price] : null;
            $rows = [
                ['purchase', 'FLEET-ELANTRA', 'فهد السبيعي', 'new', ['pay' => 'cash', 'buyer' => 'person', 'items' => array_values(array_filter([$item('FLEET-ELANTRA', 1)])), 'city' => 'الرياض', 'source' => 'social']],
                ['purchase', 'FLEET-HIACE', 'شركة المسار للنقل', 'contacted', ['pay' => 'finance', 'buyer' => 'company', 'company' => 'شركة المسار للنقل', 'items' => array_values(array_filter([$item('FLEET-HIACE', 4), $item('FLEET-HILUX', 2)])), 'city' => 'جدة', 'source' => 'search']],
                ['service', null, 'نواف المطيري', 'scheduled', ['make' => 'تويوتا', 'model' => 'كامري', 'year' => 2021, 'plate' => 'ر س ع 4821', 'mileage' => 64000, 'city' => 'الرياض']],
            ];
            foreach ($rows as $i => [$kind, $sku, $name, $status, $details]) {
                VehicleLead::create(['establishment_id' => $est->id, 'online_store_id' => $store?->id, 'kind' => $kind, 'product_id' => $sku ? ($cars[$sku]->id ?? null) : null,
                    'branch_id' => $store?->branch_id, 'name' => $name, 'phone' => self::NO_PHONE, 'status' => $status, 'details' => $details,
                    'preferred_on' => $kind === 'service' ? now()->addDays(2)->toDateString() : null, 'preferred_time' => $kind === 'service' ? 'morning' : null, 'created_at' => now()->subHours(2 + $i * 5)]);
            }
            $changed = true;
        }

        return $changed;
    }

    /** طلبات العملاء من صفحات السيارات: تجربة قيادة وتمويل وعرض سعر، بحالات مختلفة */
    private function leads(int $estId): void
    {
        $store = OnlineStore::where('establishment_id', $estId)->first();
        $cars = Product::withTemplates()->where('establishment_id', $estId)->where('sku', 'like', 'FLEET-%')->pluck('id', 'sku');
        $rows = [
            ['test_drive', 'FLEET-LX600', 'ماجد القحطاني', self::NO_PHONE, 'new', 2, 'evening', null],
            ['test_drive', 'FLEET-MUSTANG', 'ريان الشمري', self::NO_PHONE, 'scheduled', 1, 'afternoon', null],
            ['test_drive', 'FLEET-LUCID', 'هند الزهراني', self::NO_PHONE, 'new', 3, 'morning', null],
            ['finance', 'FLEET-LC300', 'سلطان العنزي', self::NO_PHONE, 'contacted', null, null, ['provider' => 'تمويل بنكي', 'rate' => 3.25, 'price' => 309900, 'down_pct' => 20, 'down' => 61980, 'term' => 60, 'monthly' => Vehicles::monthly(309900, 61980, 3.25, 60), 'salary' => 22000, 'employer' => 'قطاع خاص']],
            ['finance', 'FLEET-CARNIVAL', 'أمل الدوسري', self::NO_PHONE, 'new', null, null, ['provider' => 'تمويل تأجيري', 'rate' => 3.5, 'price' => 179900, 'down_pct' => 15, 'down' => 26985, 'term' => 48, 'monthly' => Vehicles::monthly(179900, 26985, 3.5, 48), 'salary' => 14500, 'employer' => 'قطاع حكومي']],
            ['quote', 'FLEET-HIACE', 'شركة الرحلة للنقل', self::NO_PHONE, 'new', null, null, null],
            ['quote', 'FLEET-NPR', 'مؤسسة البرد للتوزيع', self::NO_PHONE, 'contacted', null, null, null],
            ['test_drive', 'FLEET-MODELY', 'عبدالعزيز الغامدي', self::NO_PHONE, 'done', -2, 'evening', null],
        ];
        foreach ($rows as $i => [$kind, $sku, $name, $phone, $status, $day, $time, $details]) {
            VehicleLead::create(['establishment_id' => $estId, 'online_store_id' => $store?->id, 'kind' => $kind, 'product_id' => $cars[$sku], 'branch_id' => $store?->branch_id,
                'name' => $name, 'phone' => $phone, 'status' => $status, 'preferred_on' => $day === null ? null : now()->addDays($day)->toDateString(), 'preferred_time' => $time,
                'details' => $details, 'note' => $kind === 'quote' ? 'نحتاج 3 مركبات بفاتورة ضريبية باسم الشركة.' : null, 'created_at' => now()->subHours(3 + $i * 7)]);
        }
    }

    /** عروض أسعار لعملاء المعرض: مرسل، ومقبول، ومسودة لشركة */
    private function quotations(CashRegister $register, User $owner): void
    {
        $estId = $register->branch->establishment_id;
        $car = fn ($sku) => Product::withTemplates()->where('establishment_id', $estId)->where('sku', $sku)->value('id');
        $customers = Party::where('establishment_id', $estId)->where('is_customer', true)->orderBy('id')->get();
        $svc = app(QuotationService::class);
        $base = ['branch_id' => $register->branch_id, 'valid_until' => now()->addDays(10)->toDateString(), 'terms' => 'السعر شامل ضريبة القيمة المضافة، ويشمل التسجيل واللوحات والتأمين الشامل لسنة.'];
        $q = $svc->save(null, $base + ['party_id' => $customers[2]->id ?? null, 'items' => [['product_id' => $car('FLEET-LC300'), 'quantity' => 1, 'discount' => 4900]]], $owner);
        $svc->markSent($q);
        $q = $svc->save(null, $base + ['party_id' => $customers[3]->id ?? null, 'items' => [['product_id' => $car('FLEET-CARNIVAL'), 'quantity' => 1]]], $owner);
        $svc->accept($svc->markSent($q));
        $svc->save(null, $base + ['buyer_name' => 'شركة الرحلة للنقل', 'buyer_phone' => self::NO_PHONE, 'items' => [['product_id' => $car('FLEET-HIACE'), 'quantity' => 3, 'discount' => 6000]]], $owner);
    }

    /** توقيع رابط الدخول المباشر لحساب معاينة (TAS-3174): ثابت لكل حساب ومشتق من مفتاح التطبيق، فلا يُخمَّن */
    public static function signature(string $key): string
    {
        return substr(hash_hmac('sha256', 'demo-enter|'.$key, (string) config('app.key')), 0, 32);
    }

    public static function enterUrl(string $key): string
    {
        return route('demo.enter', ['key' => $key, 'sig' => self::signature($key)]);
    }
}
