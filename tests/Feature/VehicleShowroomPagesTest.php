<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Models\VehicleLead;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * معرض السيارات أقوى من المرجع (TAS-3952): «طلب شراء» بدل السلة، وتفصيل السعر وملاحظته، وأهم المواصفات على البطاقة،
 * وصفحات المعرض العامة (حاسبة التمويل بنسبة الاستقطاع والدفعة الأخيرة، وطلب الشراء للأفراد والشركات، وتجربة القيادة، وموعد الصيانة).
 */
class VehicleShowroomPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $car;

    private Product $suv;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles', 'deposits', 'serials']]);
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true, 'phone' => '0551234567']);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'stock', 'is_active' => true], $extra));
        $this->car = $mk(['sku' => 'CAMRY', 'name' => 'تويوتا كامري 2026', 'vehicle' => ['condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'هجين', 'horsepower' => 225]]]);
        $this->suv = $mk(['sku' => 'LC', 'name' => 'لاند كروزر 2026', 'price' => 300000, 'vehicle' => ['condition' => 'new']]);
    }

    private function url(): string
    {
        return route('store.vehicle-lead', $this->store->slug);
    }

    public function test_the_car_page_asks_for_a_purchase_request_instead_of_the_cart(): void
    {
        $page = $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk();
        $page->assertSee('bb-req', false)->assertSee('data-veh-lead="purchase"', false)->assertSee('طلب شراء')
            ->assertDontSee('الدفع عند الاستلام: نقدًا أو بالشبكة')->assertDontSee('id="pickupRow"', false);

        // التاجر يختار الشراء من السلة: تعود السلة والدفع عند الاستلام
        $this->est->update(['settings' => ['vehicles' => ['sale' => ['mode' => 'cart']]]]);
        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()
            ->assertDontSee('data-veh-lead="purchase"', false)->assertSee('الدفع عند الاستلام: نقدًا أو بالشبكة');
    }

    public function test_the_price_shows_before_vat_and_the_merchant_note(): void
    {
        $this->est->update(['vat_number' => '300000000000003', 'settings' => ['vehicles' => ['sale' => ['note' => 'الأسعار لا تشمل اللوحات والتأمين.', 'note_en' => 'Prices exclude plates and insurance.']]]]);
        $this->car->update(['vat_rate' => 15]);
        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()
            ->assertSee('id="vatBreak" data-vat="15"', false)->assertSee('الأسعار لا تشمل اللوحات والتأمين.');
        $this->assertSame('الأسعار لا تشمل اللوحات والتأمين.', Vehicles::priceNote($this->est->fresh()));
        app()->setLocale('en');
        $this->assertSame('Prices exclude plates and insurance.', Vehicles::priceNote($this->est->fresh()));
    }

    public function test_car_cards_show_key_specs_and_open_the_car_for_a_purchase_request(): void
    {
        $html = $this->get(route('store.products', $this->store->slug))->assertOk()->assertSee('data-card-car', false)
            ->assertSee('<span data-card-cart-label>طلب شراء</span>', false)->assertSee('2026')->assertSee('هجين')->getContent();
        $this->assertStringNotContainsString('data-add="'.$this->car->id.'"', $html);
        $this->assertStringContainsString('100,000', $html);
        $this->assertStringNotContainsString('100,000.00', $html);
        // بوضع السلة يعود زر السلة (والسيارة بلا مخزون: «نبّهني عند التوفر»)
        $this->est->update(['settings' => ['vehicles' => ['sale' => ['mode' => 'cart']]]]);
        $this->get(route('store.products', $this->store->slug))->assertDontSee('<span data-card-cart-label>طلب شراء</span>', false)->assertSee('نبّهني عند التوفر');
    }

    public function test_the_store_filters_cars_by_exterior_colour_with_swatches(): void
    {
        $this->car->update(['vehicle' => ['condition' => 'new', 'values' => ['exterior_color' => 'أحمر']]]);
        $this->suv->update(['vehicle' => ['condition' => 'new', 'values' => ['exterior_color' => 'أبيض']]]);
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertSee('اللون الخارجي')
            ->assertSee('name="sp[exterior_color][]" value="أحمر"', false)->assertSee('background: #c8102e', false);
        $this->get(route('store.products', [$this->store->slug, 'sp' => ['exterior_color' => ['أحمر']]]))->assertSee('تويوتا كامري 2026')->assertDontSee('لاند كروزر 2026');
        $this->followingRedirects()->get(route('store.products', [$this->store->slug, 'lang' => 'en']))->assertSee('Exterior colour')->assertSee('Red');
    }

    public function test_brand_names_follow_the_page_language_and_keep_their_filter_value(): void
    {
        $brand = \App\Models\Brand::create(['establishment_id' => $this->est->id, 'name' => 'تويوتا', 'name_en' => 'Toyota']);
        $this->car->update(['brand_id' => $brand->id]);
        $this->suv->update(['brand_id' => $brand->id]);
        $html = $this->followingRedirects()->get(route('store.products', [$this->store->slug, 'lang' => 'en']))->assertOk()->getContent();
        $this->assertStringContainsString('name="brand[]" value="تويوتا"', $html);
        $this->assertMatchesRegularExpression('/tracking-wide text-slate-500">Toyota</', $html);
        $this->assertDoesNotMatchRegularExpression('/tracking-wide text-slate-500">تويوتا</', $html);
        $this->get(route('store.products', [$this->store->slug, 'brand' => ['تويوتا']]))->assertSee('تويوتا كامري 2026');
    }

    public function test_a_purchase_request_from_the_car_page_and_a_fleet_request_from_the_order_page(): void
    {
        $this->postJson($this->url(), ['kind' => 'purchase', 'product_id' => $this->car->id, 'pay' => 'cash', 'name' => 'خالد', 'phone' => '0551234000', 'city' => 'الرياض', 'source' => 'social'])->assertCreated()
            ->assertJsonPath('message', __('وصل طلب الشراء، وسيتواصل معك فريق المبيعات قريبًا.'));
        $one = VehicleLead::where('kind', 'purchase')->sole();
        $this->assertSame([$this->car->id, 'cash', 'person', 1, 'الرياض', 'social'], [$one->product_id, $one->details['pay'], $one->details['buyer'], $one->details['items'][0]['qty'], $one->details['city'], $one->details['source']]);

        // الشركة: اسمها إجباري، وعدة سيارات بعددها، والتمويل يحفظ الراتب
        $fleet = ['kind' => 'purchase', 'pay' => 'finance', 'buyer' => 'company', 'name' => 'منى', 'phone' => '0559876543', 'salary' => 20000, 'employer' => 'سابك',
            'items' => [['product_id' => $this->car->id, 'qty' => 3], ['product_id' => $this->suv->id, 'qty' => 2]]];
        $this->postJson($this->url(), $fleet)->assertStatus(422)->assertJsonValidationErrors('company');
        $this->postJson($this->url(), $fleet + ['company' => 'شركة النقل الحديث'])->assertCreated();
        $co = VehicleLead::where('phone', '0559876543')->sole();
        $this->assertEquals(['company', 'شركة النقل الحديث', [3, 2], 20000], [$co->details['buyer'], $co->details['company'], array_column($co->details['items'], 'qty'), $co->details['salary']]);
        $this->assertSame($this->car->id, $co->product_id);

        // طريقة الدفع إجبارية، ولا يُطلب ما ليس سيارة ولا أكثر من 5 سيارات
        $this->postJson($this->url(), ['kind' => 'purchase', 'product_id' => $this->car->id, 'name' => 'x', 'phone' => '0551110000'])->assertStatus(422)->assertJsonValidationErrors('pay');
        $plain = Product::where('establishment_id', $this->est->id)->whereNull('vehicle')->whereNull('parent_id')->where('is_active', true)->where('has_variants', false)->firstOrFail();
        $this->postJson($this->url(), ['kind' => 'purchase', 'pay' => 'cash', 'items' => [['product_id' => $plain->id, 'qty' => 1]], 'name' => 'x', 'phone' => '0551110001'])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson($this->url(), ['kind' => 'purchase', 'pay' => 'cash', 'items' => array_fill(0, 6, ['product_id' => $this->car->id, 'qty' => 1]), 'name' => 'x', 'phone' => '0551110002'])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->actingAs($this->owner)->get(route('vehicles.leads'))->assertOk()->assertSee('طلب شراء')->assertSee('شركة النقل الحديث')->assertSee('لاند كروزر 2026')->assertSee('× 2')
            ->assertSee('الرياض')->assertSee('عرفنا من: وسائل التواصل');
    }

    public function test_service_appointments_when_the_merchant_turns_them_on(): void
    {
        $req = ['kind' => 'service', 'make' => 'تويوتا', 'model' => 'كامري', 'year' => 2019, 'plate' => 'ابج 1234', 'mileage' => 85000, 'name' => 'سعد', 'phone' => '0551112222',
            'preferred_on' => now()->addDays(2)->toDateString(), 'preferred_time' => 'morning', 'branch_id' => $this->register->branch_id];
        $this->get(route('store.vehicle-page', [$this->store->slug, 'service']))->assertNotFound();
        $this->postJson($this->url(), $req)->assertNotFound();

        $this->est->update(['settings' => ['vehicles' => ['sale' => ['service' => true]]]]);
        $this->get(route('store.vehicle-page', [$this->store->slug, 'service']))->assertOk()->assertSee('حجز موعد صيانة')->assertSee('id="vp-plate"', false);
        $this->postJson($this->url(), array_diff_key($req, ['make' => 1]))->assertStatus(422)->assertJsonValidationErrors('make');
        $this->postJson($this->url(), $req)->assertCreated();
        $lead = VehicleLead::where('kind', 'service')->sole();
        $this->assertNull($lead->product_id);
        $this->assertSame(['تويوتا', 2019, 'ابج 1234', 'morning'], [$lead->details['make'], $lead->details['year'], $lead->details['plate'], $lead->preferred_time]);
        $this->actingAs($this->owner)->get(route('vehicles.leads'))->assertOk()->assertSee('موعد صيانة')->assertSee('تويوتا كامري 2019')->assertSee('اللوحة: ابج 1234');
        $this->actingAs($this->owner)->put(route('vehicles.leads.update', $lead), ['status' => 'scheduled', 'preferred_on' => now()->addDays(4)->toDateString()])->assertRedirect();
        $this->assertSame(now()->addDays(4)->toDateString(), $lead->fresh()->preferred_on->toDateString());
    }

    public function test_the_showroom_pages_and_their_links(): void
    {
        $slug = $this->store->slug;
        $this->get(route('store.vehicle-page', [$slug, 'order']))->assertOk()->assertSee('تويوتا كامري 2026')->assertSee('لاند كروزر 2026')->assertSee('id="vp-addItem"', false);
        $this->get(route('store.vehicle-page', [$slug, 'test-drive']).'?car='.$this->suv->public_id)->assertOk()->assertSee('value="'.$this->suv->id.'" data-price="300000" selected', false);
        $this->get(route('store.vehicle-page', [$slug, 'finance']))->assertOk()->assertSee('id="vp-showMax"', false)->assertSee('القسط يتجاوز نسبة الاستقطاع المسموحة (33%).')->assertDontSee('id="vp-bal"', false);
        $this->get(route('store.show', $slug))->assertOk()->assertSee('data-footer-cars', false)->assertSee(route('store.vehicle-page', [$slug, 'finance']), false)
            ->assertDontSee(route('store.vehicle-page', [$slug, 'service']), false);
        $this->get(route('store.product', [$slug, $this->car->public_id]))->assertSee('data-veh-fullcalc', false);

        // التمويل وتجربة القيادة الموقوفان: صفحتاهما غير موجودتين
        $this->est->update(['settings' => ['vehicles' => ['finance' => ['on' => false], 'test_drive' => false]]]);
        $this->get(route('store.vehicle-page', [$slug, 'finance']))->assertNotFound();
        $this->get(route('store.vehicle-page', [$slug, 'test-drive']))->assertNotFound();
        // متجر بلا إضافة المعرض
        $this->est->update(['addons' => ['online_store']]);
        $this->get(route('store.vehicle-page', [$slug, 'order']))->assertNotFound();
    }

    public function test_finance_with_obligations_and_a_balloon_payment(): void
    {
        // المعادلة: (90000 × (1 + 3.75% × 5) − 10000) ÷ 60
        $this->assertEquals(round((90000 * 1.1875 - 10000) / 60, 2), Vehicles::monthly(100000, 10000, 3.75, 60, 10000));
        $this->assertEquals(Vehicles::monthly(100000, 10000, 3.75, 60), Vehicles::monthly(100000, 10000, 3.75, 60, 0));
        // أقصى سعر: 33% من 15000 بعد التزامات 1000 = 3950 شهريًا، ودفعة 10%، و60 شهرًا
        $max = Vehicles::maxPrice(15000, 1000, 33, 10, 0, 3.75, 60);
        $this->assertEqualsWithDelta(3950, Vehicles::monthly($max, $max * 0.1, 3.75, 60), 1);
        $this->assertSame(0.0, Vehicles::maxPrice(5000, 2000, 33, 10, 0, 3.75, 60));

        $this->est->update(['settings' => ['vehicles' => ['finance' => ['balloon' => 30]]]]);
        $this->get(route('store.vehicle-page', [$this->store->slug, 'finance']))->assertOk()->assertSee('id="vp-bal"', false);
        // الدفعة الأخيرة لا تتجاوز حد التاجر
        $this->postJson($this->url(), ['kind' => 'finance', 'product_id' => $this->car->id, 'name' => 'منى', 'phone' => '0559876543', 'provider' => 0, 'down' => 10, 'term' => 60, 'balloon' => 45, 'salary' => 15000, 'obligations' => 1000])->assertCreated();
        $d = VehicleLead::where('kind', 'finance')->sole()->details;
        $this->assertEquals([30, 30000, 1000], [$d['balloon_pct'], $d['balloon'], $d['obligations']]);
        $this->assertEquals(Vehicles::monthly(100000, 10000, 3.75, 60, 30000), $d['monthly']);
        $this->actingAs($this->owner)->get(route('vehicles.leads'))->assertSee('الدفعة الأخيرة 30,000')->assertSee('الالتزامات 1,000 شهريًا');
    }

    public function test_finance_offers_show_each_provider_with_its_perks(): void
    {
        $base = ['down' => 20, 'deposit_type' => 'amount', 'deposit_value' => 2000, 'hold_days' => 3, 'refund' => 'full', 'deposit_on' => 1, 'finance_on' => 1, 'test_drive' => 1, 'dbr' => 33, 'balloon' => 0];
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), $base + ['providers' => [
            ['name' => 'مصرف الراجحي', 'rate' => 3.75, 'min_down' => 0, 'max_term' => 60, 'perks' => "موافقة خلال 24 ساعة\n\n  تأمين مجاني للسنة الأولى  \nأ\nب\nج\nد", 'perks_en' => "Approval in 24 hours\nFree first-year insurance"],
            ['name' => 'تمويل تأجيري', 'rate' => 3.95, 'min_down' => 10, 'max_term' => 48],
        ]])->assertSessionHasNoErrors();
        $p = Vehicles::settings($this->est->fresh())['finance']['providers'];
        $this->assertSame(['موافقة خلال 24 ساعة', 'تأمين مجاني للسنة الأولى', 'أ', 'ب', 'ج'], $p[0]['perks']); // الأسطر الفارغة تسقط، وحتى 5
        $this->assertSame([], $p[1]['perks']);
        $this->actingAs($this->owner)->get(route('vehicles.settings'))->assertOk()->assertSee("موافقة خلال 24 ساعة\nتأمين مجاني للسنة الأولى", false);

        $page = $this->get(route('store.vehicle-page', [$this->store->slug, 'finance']))->assertOk();
        $page->assertSee('data-vp-offers', false)->assertSee('عروض التمويل')->assertSee('موافقة خلال 24 ساعة')->assertSee('بلا دفعة أولى')->assertSee('دفعة أولى من 10%')->assertSee('حتى 48 شهرًا');
        $this->assertSame(2, substr_count($page->getContent(), 'data-offer="'));
        $this->get('/s/cars?lang=en');
        $this->get(route('store.vehicle-page', [$this->store->slug, 'finance']))->assertSee('Free first-year insurance')->assertSee('Finance offers');
        $this->get('/s/cars?lang=ar');

        // جهة واحدة بلا مزايا: لا قسم عروض
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), $base + ['providers' => [['name' => 'مصرف الراجحي', 'rate' => 3.75, 'min_down' => 0, 'max_term' => 60]]]);
        $this->get(route('store.vehicle-page', [$this->store->slug, 'finance']))->assertOk()->assertDontSee('data-vp-offers', false);
    }

    public function test_settings_save_the_sale_mode_note_and_finance_limits(): void
    {
        $base = ['down' => 20, 'deposit_type' => 'amount', 'deposit_value' => 2000, 'hold_days' => 3, 'refund' => 'full', 'deposit_on' => 1, 'finance_on' => 1, 'test_drive' => 1,
            'providers' => [['name' => 'مصرف الراجحي', 'rate' => 3.75, 'min_down' => 0, 'max_term' => 60]]];
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), $base + ['sale_mode' => 'cart', 'price_note' => 'شامل الضريبة', 'price_note_en' => 'VAT incl.', 'service_on' => 1, 'dbr' => 45, 'balloon' => 25])->assertSessionHasNoErrors();
        $s = Vehicles::settings($this->est->fresh());
        $this->assertSame(['mode' => 'cart', 'note' => 'شامل الضريبة', 'note_en' => 'VAT incl.', 'service' => true], $s['sale']);
        $this->assertEquals([45, 25], [$s['finance']['dbr'], $s['finance']['balloon']]);
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), $base + ['dbr' => 90])->assertSessionHasErrors('dbr');
        $this->actingAs($this->owner)->get(route('vehicles.settings'))->assertOk()->assertSee('data-sale-settings', false)->assertSee('VAT incl.');
    }
}
