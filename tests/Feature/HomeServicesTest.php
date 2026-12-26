<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\InvoiceRequest;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\ServiceAppointment;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Models\WorkOrder;
use App\Services\HomeServices;
use App\Support\WorkOrderPrint;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الصيانة المنزلية (TAS-3953): الإعداد، وطلب العميل بالسعر وخصم العدد والمنطقة، وأمر الشغل بحالاته وفاتورته، والضمان */
class HomeServicesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private OnlineStore $store;

    private Category $split;

    private Product $wash;

    private Product $gas;

    private Product $check;

    private const SHOP = ['lat' => 24.7136, 'lng' => 46.6753];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id,
            'location_id' => $this->register->location_id, 'slug' => 'home-fix', 'name' => 'صيانة المنزل', 'is_active' => true, 'pickup' => true]);
        $est = $this->owner->establishment_id;
        $this->split = Category::create(['establishment_id' => $est, 'name' => 'مكيفات سبليت', 'name_en' => 'Split ACs']);
        $svc = fn ($name, $price, $months = null) => Product::create(['establishment_id' => $est, 'category_id' => $this->split->id, 'name' => $name, 'sku' => 'AC-'.$price, 'type' => 'service', 'unit' => 'pcs',
            'price' => $price, 'cost' => 0, 'is_active' => true, 'warranty_months' => $months]);
        $this->check = $svc('فحص عطل', 50);
        $this->wash = $svc('غسيل مكيف سبليت', 100, 3);
        $this->gas = $svc('تعبئة فريون', 150, 6);
    }

    private function setUpCenter(array $extra = []): Location
    {
        $this->actingAs($this->owner)->get(route('work-orders.home'))->assertOk()->assertSee('ابدأ الصيانة المنزلية');
        $this->post(route('work-orders.home.create'), ['branch_id' => $this->register->branch_id])->assertSessionHasNoErrors();
        $center = HomeServices::center($this->owner->establishment_id);
        $this->put(route('work-orders.home.save'), $extra + [
            'devices' => [['on' => 1, 'category_id' => $this->split->id, 'base_product_id' => $this->check->id]],
            'min_visit' => 0, 'lat' => self::SHOP['lat'], 'lng' => self::SHOP['lng'],
            'zones' => json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 10, 'fee' => 30]]),
            'booking' => ['on' => 1, 'from' => '08:00', 'to' => '20:00', 'slot' => 120, 'capacity' => 1, 'days' => range(0, 6)],
        ])->assertSessionHasNoErrors();

        return $center->fresh();
    }

    private function tomorrow(): string
    {
        return now(config('app.display_timezone'))->addDay()->toDateString();
    }

    private function order(array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('store.services.store', $this->store->slug), $over + [
            'devices' => [['id' => $this->split->id, 'units' => 3, 'services' => [$this->wash->id]]],
            'lat' => self::SHOP['lat'] + 0.01, 'lng' => self::SHOP['lng'], 'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية'],
            'date' => $this->tomorrow(), 'time' => '10:00', 'name' => 'سارة', 'phone' => '0551112233', 'problem' => 'لا يبرد',
        ]);
    }

    public function test_settings_store_page_quote_with_quantity_tiers_zone_and_minimum(): void
    {
        $center = $this->setUpCenter();
        $s = HomeServices::settings($center);
        $this->assertSame([['category_id' => $this->split->id, 'base_product_id' => $this->check->id]], $s['devices']);
        $this->assertCount(1, $s['zones']);
        $this->assertTrue($center->booking()['on']);
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم العدد', 'type' => 'qty_tiers', 'value' => 0, 'scope' => 'categories',
            'category_ids' => [$this->split->id], 'tiers' => [['min' => 3, 'percent' => 10], ['min' => 5, 'percent' => 20]], 'is_active' => true]);

        $this->get(route('store.services', $this->store->slug))->assertOk()->assertSee('غسيل مكيف سبليت')->assertSee('خصم 10% من 3 وحدات، 20% من 5 وحدات')->assertSee('data-services-link', false);
        $this->get(route('store.show', $this->store->slug))->assertSee('طلب صيانة');

        // 3 مكيفات غسيل: 300 − 10% = 270، ورسوم الزيارة 30
        $q = $this->postJson(route('store.services.quote', $this->store->slug), ['devices' => [['id' => $this->split->id, 'units' => 3, 'services' => [$this->wash->id]]],
            'lat' => self::SHOP['lat'] + 0.01, 'lng' => self::SHOP['lng']])->assertOk()->json();
        $this->assertEqualsWithDelta(30, $q['discount'], 0.001);
        $this->assertEqualsWithDelta(30, $q['visit'], 0.001);
        $this->assertTrue($q['covered']);
        $this->assertSame('قريب', $q['zone']);
        $this->assertEqualsWithDelta(300, $q['total'], 0.01); // الأسعار شاملة الضريبة في البيانات التجريبية
        $this->assertSame(['service', 'visit'], array_column($q['lines'], 'kind'));

        // جهاز بلا خدمة = الخدمة الأساسية (الفحص)، وخارج الدائرة غير مغطى
        $q = $this->postJson(route('store.services.quote', $this->store->slug), ['devices' => [['id' => $this->split->id, 'units' => 1]], 'lat' => 21.5, 'lng' => 39.2])->json();
        $this->assertFalse($q['covered']);
        $this->assertSame('فحص عطل', $q['lines'][0]['name']);

        // أقل مبلغ للزيارة 120: الفحص 50 + الزيارة 30 = 80، فتُضاف تكملة 40
        $center->update(['settings' => array_replace_recursive($center->settings, ['home' => ['min_visit' => 120]])]);
        $q = $this->postJson(route('store.services.quote', $this->store->slug), ['devices' => [['id' => $this->split->id, 'units' => 1]], 'lat' => self::SHOP['lat'], 'lng' => self::SHOP['lng']])->json();
        $this->assertEqualsWithDelta(40, $q['topup'], 0.001);
        $this->assertEqualsWithDelta(120, $q['total'], 0.01);
    }

    public function test_request_becomes_home_work_order_through_invoice_and_warranty(): void
    {
        $center = $this->setUpCenter();
        $this->order(['lat' => 21.5, 'lng' => 39.2])->assertStatus(422)->assertJsonValidationErrors('location');
        $this->order(['phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('phone');

        $track = $this->order()->assertOk()->json('track');
        $wo = WorkOrder::latest('id')->first();
        $this->assertSame(['home', 'store', 'new', 'مكيفات سبليت ×3'], [$wo->kind, $wo->source, $wo->status, $wo->item]);
        $this->assertNull($wo->user_id);
        $this->assertSame('0551112233', $wo->party->phone);
        $this->assertSame('العليا', $wo->intake['home']['address']['district']);
        $this->assertSame('10:00', $wo->scheduled_at->timezone(config('app.display_timezone'))->format('H:i'));
        $this->assertSame('arrived', ServiceAppointment::where('work_order_id', $wo->id)->value('status'));
        $this->assertEqualsWithDelta(330, $wo->costing()['total'], 0.01); // 300 غسيل + 30 زيارة
        $this->get($track)->assertOk()->assertSee('موعد الزيارة')->assertSee('مؤكد');

        // الوقت نفسه امتلأ (السعة 1)
        $this->order(['phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('time');

        // اللوحة: الحالات المنزلية، ولا خروج قبل إسناد الفني
        $this->actingAs($this->owner)->get(route('work-orders.show', $wo))->assertOk()->assertSee('عنوان الزيارة')->assertSee('تأكيد الموعد')->assertSee('طلبه العميل من المتجر');
        $this->get(route('work-orders.index'))->assertOk()->assertSee('في الطريق')->assertSee('من المتجر');
        $this->post(route('work-orders.status', $wo), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'on_way'])->assertSessionHasErrors('status');
        $this->put(route('work-orders.update', $wo), ['technician_id' => $this->owner->id, 'intake' => ['condition' => 'سليم']])->assertSessionHasNoErrors();
        $this->assertSame('العليا', $wo->fresh()->intake['home']['address']['district']); // العنوان لا يضيع بتعديل الأمر
        $this->post(route('work-orders.status', $wo), ['status' => 'on_way'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'delivered'])->assertSessionHasErrors('status'); // الفاتورة أولًا

        $this->post(route('work-orders.invoice', $wo), ['cash_register_id' => $this->register->id])->assertSessionHasNoErrors();
        $req = InvoiceRequest::findOrFail($wo->fresh()->invoice_request_id);
        $total = (float) $this->actingAs($this->cashier)->postJson(route('invoice-requests.accept', $req), ['payments' => [['method' => 'cash', 'amount' => 100000]]])->assertCreated()->json('total');
        $this->assertEqualsWithDelta(330, $total, 0.01);
        $this->actingAs($this->owner)->post(route('work-orders.status', $wo), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $wo->refresh();
        $this->assertSame('delivered', $wo->status);
        $this->assertNotNull($wo->warrantyUntil());
        $this->get(route('work-orders.show', $wo))->assertSee('منجز')->assertSee('فتح أمر ضمان');

        // الضمان من صفحة التتبع: أمر جديد مرتبط بلا تكلفة، ولا طلب ثانٍ وهو مفتوح
        $this->get(WorkOrderPrint::trackUrl($wo))->assertOk()->assertSee('طلب ضمان');
        $url = \Illuminate\Support\Facades\URL::signedRoute('work-orders.track.warranty', ['order' => $wo->public_id]);
        $this->post($url, ['problem' => 'عاد التسريب'])->assertRedirect();
        $claim = WorkOrder::where('warranty_of_id', $wo->id)->firstOrFail();
        $this->assertSame(['home', 'new', 0.0], [$claim->kind, $claim->status, $claim->costing()['total']]);
        $this->post($url, ['problem' => 'مرة أخرى'])->assertSessionHasErrors('problem');

        // إنجاز أمر الضمان يسجل مطالبة على أسطر الفاتورة المضمونة
        foreach (['confirmed', 'on_way', 'in_progress', 'delivered'] as $st) {
            $this->actingAs($this->owner)->post(route('work-orders.status', $claim), ['status' => $st])->assertSessionHasNoErrors();
        }
        $this->assertSame(['repair'], WarrantyClaim::where('establishment_id', $this->owner->establishment_id)->pluck('resolution')->all());
        $this->artisan('accounting:check', ['establishment' => $this->owner->establishment_id])->assertExitCode(0);
    }

    public function test_page_is_hidden_until_configured_and_settings_need_permission(): void
    {
        $this->get(route('store.services', $this->store->slug))->assertNotFound();
        $this->actingAs($this->cashier)->get(route('work-orders.home'))->assertForbidden();
        $this->setUpCenter();
        $center = HomeServices::center($this->owner->establishment_id);
        $center->update(['settings' => array_replace_recursive($center->settings, ['booking' => ['on' => false]])]);
        $this->get(route('store.services', $this->store->slug))->assertNotFound();
    }

    /** الحساب التجريبي (TAS-3953): نشاط الصيانة المنزلية يأتي بمركزه، والمعاينة بأجهزتها ومناطقها وخصم العدد وصفحة الطلب */
    public function test_demo_account_comes_ready_to_order(): void
    {
        $r = app(\App\Platform\DemoAccounts::class)->create('home', 'Secret-123456');
        $owner = User::where('email', $r['email'])->firstOrFail();
        $center = HomeServices::open($owner->establishment);
        $this->assertNotNull($center);
        $this->assertSame(['مكيفات سبليت', 'مكيفات شباك', 'غسالات', 'ثلاجات'], array_column(HomeServices::catalog($center), 'name'));
        $this->assertSame('فحص عطل مكيف سبليت', Product::find(HomeServices::catalog($center)[0]['base'])->name);
        $this->assertSame(1, Promotion::where('establishment_id', $owner->establishment_id)->where('type', 'qty_tiers')->count());
        $this->get(route('store.services', \App\Platform\DemoAccounts::slug('home')))->assertOk()->assertSee('غسيل مكيف سبليت')->assertSee('خصم 10% من 3 وحدات');
    }
}
