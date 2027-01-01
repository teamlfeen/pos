<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\RentalItem;
use App\Models\User;
use App\Models\VehicleLead;
use App\Platform\DemoAccounts;
use App\Support\ActivityCatalog;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3060: حسابات المعاينة — منشأة لكل نشاط بمتجر منشور وأصناف بصور ورصيد وعملاء ومبيعات، والسيارات بمعاينة 360° */
class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_every_profile_has_a_known_activity_and_an_image_per_item(): void
    {
        foreach (DemoAccounts::profiles() as $key => $p) {
            $this->assertNotNull(ActivityCatalog::sectorOf($p['kind']), $key);
            $n = array_sum(array_map('count', $p['items']));
            foreach (range(1, $n) as $i) {
                $this->assertFileExists(database_path("data/demo/img/{$key}/{$i}.webp"));
            }
        }
    }

    public function test_the_command_creates_ready_accounts_once(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['cars', 'rental', 'restaurant']])->assertSuccessful();

        $owner = User::where('email', DemoAccounts::email('cars'))->firstOrFail();
        $this->assertTrue(Hash::check('Demo@2026', $owner->password));
        $est = $owner->establishment;
        $this->assertContains('vehicles', $est->addons);
        $this->assertContains('online_store', $est->addons);
        // سيارة حقيقية (طلب حسن): كامري بصور مصنّفة وبانوراما داخلية، ومصدر الصور وترخيصها في الوصف
        $car = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'CAMRY-23')->firstOrFail();
        $view = Vehicles::view360Urls($car);
        $this->assertSame([], (array) $view['spin']);
        $this->assertArrayHasKey('', (array) $view['pano']);
        $this->assertCount(7, Vehicles::photos($car));
        $this->assertEqualsCanonicalizing(['int', 'int', 'eng'], array_values(Vehicles::data($car)['photos']));
        $this->assertStringContainsString('CC BY-SA 4.0', $car->description);
        // الدوران الخارجي: ثماني لقطات حقيقية حول كامري 2025 واحدة
        $hybrid = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'CAMRY-25')->firstOrFail();
        $this->assertCount(8, ((array) Vehicles::view360Urls($hybrid)['spin'])['']);
        $this->assertCount(5, Vehicles::photos($hybrid));
        foreach (Vehicles::view360Paths($hybrid) as $path) {
            Storage::disk('local')->assertExists($path);
        }
        // ست فواتير للإكسسوارات وسيارتان مبيعتان من الأسطول (TAS-3174)
        $this->assertSame(8, Invoice::where('establishment_id', $est->id)->count());
        $store = OnlineStore::where('establishment_id', $est->id)->firstOrFail();
        $this->get(route('store.show', $store->slug))->assertOk();
        $this->get(route('store.product', [$store->slug, $car->public_id]))->assertOk()->assertSee('vehicle-360', false);
        $this->actingAs($owner)->get(route('vehicles.show', $car))->assertOk();

        $rental = User::where('email', DemoAccounts::email('rental'))->firstOrFail()->establishment;
        $this->assertSame(8, RentalItem::where('establishment_id', $rental->id)->count());
        $food = User::where('email', DemoAccounts::email('restaurant'))->firstOrFail()->establishment;
        $this->assertSame('restaurant', $food->business_mode);
        $this->assertNotNull(Product::where('establishment_id', $food->id)->where('sku', 'D001')->value('image_path'));

        // التشغيل مرة أخرى لا يكرر شيئًا
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $this->assertSame(1, User::where('email', DemoAccounts::email('cars'))->count());
        $this->assertSame(8, Invoice::where('establishment_id', $est->id)->count());
    }

    /** BUG-4323: عملاء المعاينة بنوع صالح، فتفتح قائمة العملاء وملف العميل */
    public function test_preview_customers_list_opens(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['rental']])->assertSuccessful();
        $owner = User::where('email', DemoAccounts::email('rental'))->firstOrFail();
        $party = Party::where('establishment_id', $owner->establishment_id)->where('code', 'C-0001')->firstOrFail();
        $this->assertArrayHasKey($party->kind, Party::KINDS);

        $this->actingAs($owner)->get(route('customers'))->assertOk()->assertSee($party->name);
        $this->get(route('parties.show', $party))->assertOk();
    }

    /** BUG-4319: صورة قسم أو صنف تعذّر تحميلها تُستبدل بالبديل (الحرف الأول) لا بإطار فارغ */
    public function test_store_images_carry_a_fallback_when_the_file_fails(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['supermarket']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('supermarket'))->firstOrFail()->establishment;
        $store = OnlineStore::where('establishment_id', $est->id)->firstOrFail();

        $html = $this->get(route('store.show', $store->slug))->assertOk()->assertSee("hasAttribute('data-fb')", false)->getContent();
        $this->assertMatchesRegularExpression('#<img src="[^"]*/media/categories/[^"]+"[^>]* data-fb="[^"]+" data-fb-class="#u', $html);
        $this->assertMatchesRegularExpression('#<img src="[^"]*/media/products/[^"]+"[^>]* data-card-img data-fb="[^"]+"#u', $html);
    }

    /** TAS-3174: المعرض بكل أنواع السيارات بأرقام هيكل، وطلبات وعروض أسعار وألوانه، ويُستكمل به معرض قديم مرة واحدة */
    public function test_the_showroom_has_every_car_type_with_vins_leads_and_quotes(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('cars'))->firstOrFail()->establishment;
        $fleet = require database_path('data/demo/cars/fleet.php');
        $cars = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'like', 'FLEET-%')->with('category')->get()->keyBy('sku');
        $this->assertCount(count($fleet), $cars);
        foreach (['سيدان', 'دفع رباعي', 'بيك أب', 'فاخرة', 'كهربائية', 'رياضية', 'عائلية', 'تجارية', 'سيارات مستعملة'] as $type) {
            $this->assertTrue($cars->contains(fn ($c) => $c->category->name === $type), $type);
        }
        $credits = json_decode(file_get_contents(database_path('data/demo/cars/fleet/CREDITS.json')), true);
        foreach ($fleet as $key => $c) {
            $car = $cars[$c['sku']];
            $this->assertTrue($car->track_serials && Vehicles::isVehicle($car), $key);
            $this->assertCount(count($c['photos']), Vehicles::photos($car), $key);
            $this->assertCount(count($c['photos']), $credits[$key], $key);
            $this->assertStringContainsString($credits[$key][0]['license'], $car->description);
            $this->assertSame($c['condition'] === 'used', Vehicles::inspectionReport($car) !== null, $key);
            $this->assertLessThan(round($c['price'] / 1.15, 2), $c['cost'], $key); // السعر شامل الضريبة: البيع بربح لا بخسارة
            $vins = array_column(Vehicles::units($car), 'serial');
            $this->assertCount($c['units'] - (in_array($key, ['elantra', 'hilux'], true) ? 1 : 0), $vins, $key);
            foreach ($vins as $vin) {
                $this->assertMatchesRegularExpression('/^[A-HJ-NPR-Z0-9]{17}$/', $vin);
            }
        }
        $this->assertSame(['سيدان'], Product::withTemplates()->whereIn('sku', ['CAMRY-23', 'CAMRY-25'])->where('establishment_id', $est->id)->with('category')->get()->pluck('category.name')->unique()->values()->all());
        // 8 طلبات من صفحات السيارات، وطلبا شراء وموعد صيانة من صفحات المعرض (TAS-3952)
        $this->assertSame(11, VehicleLead::where('establishment_id', $est->id)->count());
        $this->assertSame(['purchase' => 2, 'service' => 1], VehicleLead::where('establishment_id', $est->id)->whereIn('kind', ['purchase', 'service'])->get()->countBy('kind')->sortKeys()->all());
        $this->assertTrue(Vehicles::settings($est->fresh())['sale']['service']);
        $this->assertEqualsCanonicalizing(['sent', 'accepted', 'draft'], Quotation::where('establishment_id', $est->id)->pluck('status')->all());
        $this->assertSame(DemoAccounts::SHOWROOM_THEME['light']['primary'], $est->fresh()->settings['theme']['light']['primary']);

        $store = OnlineStore::where('establishment_id', $est->id)->firstOrFail();
        $this->get(route('store.show', $store->slug))->assertOk()->assertSee('لوسيد إير تورنج 2025');
        $this->get(route('store.product', [$store->slug, $cars['FLEET-S500-22']->public_id]))->assertOk();

        // ما ينقص من المعرض يُستكمل مرة واحدة، والموجود لا يتكرر
        VehicleLead::where('establishment_id', $est->id)->delete();
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $this->assertSame(11, VehicleLead::where('establishment_id', $est->id)->count());
        $this->assertSame(count($fleet), Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'like', 'FLEET-%')->count());
        $this->assertSame(3, Quotation::where('establishment_id', $est->id)->count());
    }

    /** TAS-3174 (طلب حسن): لا رقم تواصل غير 0000000000 في المعرض، ولا رقم ضريبي ولا سجل ولا واتساب ولا جهات حقيقية، حتى للحساب الموجود قبل التصحيح */
    public function test_the_showroom_shows_nothing_unreal(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $owner = User::where('email', DemoAccounts::email('cars'))->firstOrFail();
        $est = $owner->establishment;
        $store = OnlineStore::where('establishment_id', $est->id)->firstOrFail();
        // حساب أُنشئ قبل التصحيح: رقم حقيقي الشكل ورقم ضريبي وجهة تمويل حقيقية
        $owner->update(['phone' => '0562854342']);
        $store->update(['phone' => '0562854342', 'design' => array_diff_key((array) $store->design, ['footer' => 1])]);
        $est->update(['vat_number' => '300077297064703', 'cr_number' => '1037604592']);
        $lead = VehicleLead::where('establishment_id', $est->id)->whereNotNull('details')->firstOrFail();
        $lead->update(['phone' => '0532214678', 'details' => ['provider' => 'تمويل الراجحي', 'employer' => 'أرامكو السعودية'] + $lead->details]);

        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();

        $this->assertSame(DemoAccounts::NO_PHONE, $owner->fresh()->phone);
        $this->assertNull($est->fresh()->vat_number);
        $this->assertNull($est->fresh()->cr_number);
        $this->assertSame([DemoAccounts::NO_PHONE], VehicleLead::where('establishment_id', $est->id)->pluck('phone')->unique()->values()->all());
        $this->assertSame(['تمويل بنكي', 'قطاع خاص'], [$lead->fresh()->details['provider'], $lead->fresh()->details['employer']]);
        $this->assertSame([DemoAccounts::NO_PHONE], Party::where('establishment_id', $est->id)->whereNotNull('phone')->pluck('phone')->unique()->values()->all());
        $html = $this->get(route('store.show', $store->slug))->assertOk()->assertSee(DemoAccounts::NO_PHONE)->getContent();
        $this->assertStringNotContainsString('0562854342', $html);
        $this->assertStringNotContainsString('wa.me', $html);
        $this->assertStringNotContainsString('الرقم الضريبي', $html);
        $this->assertStringNotContainsString('ضمان الوكيل', $html);
        $this->assertSame(['تمويل بنكي', 'تمويل تأجيري'], array_column(Vehicles::settings($est->fresh())['finance']['providers'], 'name'));
        // TAS-3952: بلا رقم ظاهر يبقى المعرض مسجلًا في الضريبة، فصفحة السيارة تعرض «شامل الضريبة» وتفصيل السعر قبل الضريبة
        $this->assertTrue($est->fresh()->chargesVat());
        $car = Product::where('establishment_id', $est->id)->where('sku', 'FLEET-MODELY')->firstOrFail();
        $page = $this->get(route('store.product', [$store->slug, $car->public_id]))->assertOk()
            ->assertSee('id="vatBreak" data-vat="15"', false)->assertSee('شامل الضريبة')->getContent();
        $this->assertStringNotContainsString('الرقم الضريبي', $page);
    }

    /** TAS-3174: الرابط الموقّع يفتح لوحة تحكم حساب المعاينة بلا كلمة مرور، ولا يفتح حسابًا آخر */
    /** لفين الطبي (TAS-3064): عيادات وأطباء وشركات تأمين بفئات ومرضى، وزيارات بكل الحالات منها واحدة مفوترة بمطالبة */
    public function test_the_medical_preview_has_clinics_insurance_patients_and_visits(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['medical']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('medical'))->firstOrFail()->establishment;

        $this->assertContains('medical', $est->addons);
        $this->assertSame(5, \App\Models\MedicalClinic::where('establishment_id', $est->id)->count());
        $this->assertSame(3, \App\Models\AppointmentProvider::where('establishment_id', $est->id)->whereNotNull('medical_clinic_id')->count());
        $this->assertSame(2, \App\Models\InsurancePlan::whereHas('company', fn ($q) => $q->where('establishment_id', $est->id))->count());
        $this->assertSame(5, \App\Models\PatientProfile::where('establishment_id', $est->id)->count());
        $visits = \App\Models\MedicalVisit::where('establishment_id', $est->id)->pluck('status')->countBy()->all();
        $this->assertEquals(['billed' => 1, 'done' => 1, 'in_room' => 1, 'waiting' => 2], $visits);
        $this->assertTrue(\App\Models\InsuranceClaimLine::whereHas('invoice', fn ($q) => $q->where('establishment_id', $est->id))->exists());

        // مرة ثانية لا تكرر شيئًا
        $this->artisan('demo:accounts', ['keys' => ['medical']])->assertSuccessful();
        $this->assertSame(5, \App\Models\MedicalVisit::where('establishment_id', $est->id)->count());
    }

    /** الصيدلية (TAS-2980): بدائل جنيسة بالمادة الفعالة والتركيز، وصنف نافد، ودواء بوصفة لا يدخل المبيعات، ووصفة زيارة في المجمع الطبي */
    public function test_the_pharmacy_preview_has_generics_an_out_of_stock_drug_and_prescriptions(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['pharmacy', 'medical']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('pharmacy'))->firstOrFail()->establishment;

        $panadol = Product::where('establishment_id', $est->id)->where('name_en', 'Panadol 500 mg tablets')->firstOrFail();
        $this->assertEqualsCanonicalizing(['أدول 500 ملغ أقراص', 'فيفادول 500 ملغ أقراص'],
            Product::where('establishment_id', $est->id)->where('drug_key', $panadol->drug_key)->whereKeyNot($panadol->id)->pluck('name')->all());
        $this->assertSame(0.0, (float) \Illuminate\Support\Facades\DB::table('stock_levels')->where('product_id', $panadol->id)->sum('quantity'));
        $rx = Product::where('establishment_id', $est->id)->where('rx_required', true)->pluck('id');
        $this->assertCount(2, $rx);
        $this->assertFalse(\App\Models\InvoiceItem::whereIn('product_id', $rx)->exists());
        $this->assertTrue(\App\Models\Invoice::where('establishment_id', $est->id)->exists());
        $this->assertSame('pharmacy', \App\Platform\PreviewLinks::profiles()['medical_supplies']);
        $this->assertSame('medical', \App\Platform\PreviewLinks::profiles()['clinic']);

        $med = User::where('email', DemoAccounts::email('medical'))->firstOrFail()->establishment;
        $visit = \App\Models\MedicalVisit::where('establishment_id', $med->id)->where('status', 'done')->firstOrFail();
        $this->assertSame(['باراسيتامول 500 ملغ', 'أوغمنتين 1 غ'], $visit->drugs->pluck('name')->all());
        $this->assertNotNull($visit->drugs->first()->product_id);
    }

    /** الهدايا والورد (TAS-2934): الإضافة مفعّلة، والباقات بمجموعتي التغليف والإضافات وخيارات مصوّرة، ومناسبة سارية الآن */
    public function test_the_flowers_preview_has_gifting_with_pictured_options_and_a_running_occasion(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17));
        $this->artisan('demo:accounts', ['keys' => ['flowers']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('flowers'))->firstOrFail()->establishment->refresh();

        $this->assertTrue(\App\Support\Gifting::on($est));
        $bouquet = Product::where('establishment_id', $est->id)->where('name', 'باقة ورد أحمر 25 وردة')->firstOrFail();
        $this->assertSame(['التغليف', 'أضف لهديتك'], $bouquet->modifierGroups()->pluck('name')->all());
        $this->assertSame(3, \App\Models\ModifierOption::whereIn('modifier_group_id', $bouquet->modifierGroups()->pluck('modifier_groups.id'))->whereNotNull('image')->count());
        $this->assertContains('winter', array_column(\App\Support\Gifting::activeOccasions($est), 'key'));
        $this->assertSame(5, \App\Support\Gifting::settings($est)['capacity']);
        $this->assertTrue((bool) OnlineStore::where('establishment_id', $est->id)->value('delivery'));
    }

    public function test_the_signed_link_opens_only_a_preview_account(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $owner = User::where('email', DemoAccounts::email('cars'))->firstOrFail();

        $this->get(DemoAccounts::enterUrl('cars'))->assertRedirect();
        $this->assertAuthenticatedAs($owner);
        $this->get(route('dashboard'))->assertOk();

        auth()->logout();
        $this->get(route('demo.enter', ['key' => 'cars', 'sig' => str_repeat('0', 32)]))->assertNotFound();
        $this->get(route('demo.enter', ['key' => 'mobiles', 'sig' => DemoAccounts::signature('mobiles')]))->assertNotFound(); // لم يُنشأ
        $this->assertGuest();
        // حساب حقيقي بالبريد نفسه خارج نطاق المعاينة لا يُفتح: المفتاح غير معروف
        $this->get(route('demo.enter', ['key' => 'owner', 'sig' => DemoAccounts::signature('owner')]))->assertNotFound();
        $this->assertGuest();
        // مستخدم حقيقي مسجّل يُخرج أولًا ثم يدخل حساب المعاينة
        $real = User::where('role', 'owner')->where('email', 'not like', '%@'.DemoAccounts::DOMAIN)->firstOrFail();
        $this->actingAs($real)->get(DemoAccounts::enterUrl('cars'))->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_an_interrupted_account_is_completed_without_duplicates(): void
    {
        $demo = app(DemoAccounts::class);
        $demo->create('supermarket', 'Demo@2026');
        $est = User::where('email', DemoAccounts::email('supermarket'))->firstOrFail()->establishment;
        $products = Product::where('establishment_id', $est->id)->count();
        $invoices = Invoice::where('establishment_id', $est->id)->count();
        // انقطع الإنشاء قبل المتجر
        OnlineStore::where('establishment_id', $est->id)->delete();

        $this->assertSame('completed', $demo->create('supermarket', 'Demo@2026')['status']);
        $this->assertSame($products, Product::where('establishment_id', $est->id)->count());
        // مبيعات المعاينة الست ومبيعات دوران المخزون (TAS-3968) لا تتكرر
        $this->assertGreaterThan(6, $invoices);
        $this->assertSame($invoices, Invoice::where('establishment_id', $est->id)->count());
        $this->assertSame(1, OnlineStore::where('establishment_id', $est->id)->count());
    }

    public function test_supermarket_fast_movers_sit_at_their_measured_reorder_point(): void
    {
        // TAS-3968: حساب قائم حده المحسوب أقل من رصيده (مدة توريد أقصر) يعود إلى حده، فيظهر زر الطلب التلقائي
        $demo = app(DemoAccounts::class);
        $demo->create('supermarket', 'Demo@2026');
        $owner = User::where('email', DemoAccounts::email('supermarket'))->firstOrFail();
        $est = $owner->establishment;
        $loc = \App\Models\CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->where('is_channel', false)->orderBy('id')->firstOrFail()->location_id;
        $rows = fn () => \App\Services\StockTurnover::rows($est->refresh(), collect([$loc]))->where('speed', 'fast');
        $this->assertNotEmpty($rows()->where('below', true));
        // مدة توريد يوم واحد (كما قيست في التجربة من أوامر استُلمت في يومها) تجعل الحد أقل من الرصيد
        \App\Services\StockTurnover::saveSettings($est, array_merge(\App\Services\StockTurnover::settings($est), ['lead_days' => 1]));
        $this->assertEmpty($rows()->where('below', true));
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['demo_turnover_rop' => false])])->save();

        $demo->create('supermarket', 'Demo@2026');
        $this->assertNotEmpty($rows());
        $this->assertSame($rows()->count(), $rows()->where('below', true)->count());
        $this->actingAs($owner)->get(route('stock-turnover.index'))->assertOk()->assertSee('data-turnover-order', false);
    }
}
