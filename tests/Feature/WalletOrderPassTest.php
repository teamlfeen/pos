<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Models\WalletDevice;
use App\Models\WalletPass;
use App\Services\RegisterSessionService;
use App\Wallet\ApplePass;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** TAS-3936: بطاقة الطلب في محفظة الجوال بدل البيجر — رمز في الفاتورة وزر في إيصال المنيو، وإشعار حين يجهز الطلب */
class WalletOrderPassTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signupStore([
            'store_name' => 'مطعم النداء', 'owner_name' => 'ميهاد', 'email' => 'pager@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'pager@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        // شهادة موقّعة ذاتيًا بدل شهادة Pass Type ID، ومفتاح حساب خدمة Google للتجربة (كما في WalletPassTest)
        $this->dir = sys_get_temp_dir().'/wallet-order-'.uniqid();
        mkdir($this->dir);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.pos'], $key), null, $key, 30), $certPem);
        openssl_pkey_export($key, $keyPem);
        file_put_contents($this->dir.'/pass.pem', $certPem.$keyPem);
        file_put_contents($this->dir.'/wwdr.pem', $certPem);
        $gkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($gkey, $gPem);
        file_put_contents($this->dir.'/google.json', json_encode(['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $gPem]));
        config([
            'wallet.apple' => ['pass_type_id' => 'pass.test.pos', 'team_id' => 'TEAM123456', 'certificate' => $this->dir.'/pass.pem', 'password' => '', 'wwdr' => $this->dir.'/wwdr.pem', 'push_url' => 'https://apns.test'],
            'wallet.google' => ['issuer_id' => '3388000000012345678', 'service_account' => $this->dir.'/google.json', 'api_url' => 'https://wallet.test/v1'],
        ]);
        Http::fake([
            'apns.test/*' => Http::response('', 200),
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
            'wallet.test/*' => Http::response(['id' => 'x']),
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** طلب سفري من نقطة البيع يُدفع مقدمًا فيصل المطبخ */
    private function takeaway(): array
    {
        $items = [['product_id' => $this->burger->id, 'quantity' => 2]];
        $order = RestaurantOrder::findOrFail($this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'takeaway', 'items' => $items, 'total' => 0])->assertSuccessful()->json('order.id'));
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 60]],
            'restaurant' => ['order_id' => $order->id, 'service' => 'takeaway', 'revision' => $order->fresh()->revision, 'items' => $items]])->assertSuccessful();
        $invoice = Invoice::where('restaurant_order_id', $order->id)->sole();
        $this->assertTrue(KitchenTicket::where('restaurant_order_id', $order->id)->exists());

        return [$order->fresh(), $invoice];
    }

    private function passJson(WalletPass $pass): array
    {
        return ApplePass::json($pass->fresh());
    }

    private function stateField(array $json): array
    {
        return collect($json['generic']['primaryFields'])->firstWhere('key', 'status');
    }

    public function test_the_receipt_of_an_unserved_order_carries_the_pager_code_and_the_pass_calls_the_customer_when_ready(): void
    {
        [$order, $invoice] = $this->takeaway();
        $this->get(route('invoices.print', [$invoice, 'format' => '80']))->assertOk()->assertSee('data-order-pager', false)->assertSee('طلبك رقم')->assertSee('#'.$order->number);
        $pass = WalletPass::where('restaurant_order_id', $order->id)->sole();
        $this->assertSame(['order', 'accepted'], [$pass->kind, $pass->state]);
        auth()->logout();

        // صفحة الطلب من الرمز: الرقم والحالة وزر المحفظة
        $this->get(route('wallet.member', $pass->serial))->assertOk()->assertSee('#'.$order->number)->assertSee('قيد التحضير')->assertSee('data-wallet-buttons', false);
        $json = $this->passJson($pass);
        // رقم الطلب في الرأس مقابل الشعار واسم المتجر (المرسومين في logo.png)، والحالة كبيرة (بلاغ حسن 25/12)
        $this->assertSame(['number', '#'.$order->number], [$json['generic']['headerFields'][0]['key'], $json['generic']['headerFields'][0]['value']]);
        $this->assertSame(['قيد التحضير', 'طلبك رقم '.$order->number.': %@'], [$this->stateField($json)['value'], $this->stateField($json)['changeMessage']]);
        $this->assertArrayNotHasKey('barcodes', $json);
        // تبقى على شاشة القفل من الطلب حتى التسليم: generic (لا storeCard الذي لا يأخذ بتاريخ الصلة) بفترة الطلب كلها
        $this->assertArrayNotHasKey('storeCard', $json);
        $placed = $order->created_at;
        $this->assertSame([['startDate' => $placed->toIso8601String(), 'endDate' => $placed->copy()->addDay()->toIso8601String()]], $json['relevantDates']);
        $this->assertSame($placed->toIso8601String(), $json['relevantDate']);
        // البطاقة الذكية في iOS 27 (TAS-3940): نمط Poster وزر «تتبّع الطلب»
        $this->assertArrayNotHasKey('posterGeneric', $json);
        config(['wallet.apple.poster' => true]);
        $this->assertSame('#'.$order->number, collect($this->passJson($pass)['posterGeneric']['footerFields'])->firstWhere('key', 'number')['value']);
        config(['wallet.apple.featured_actions' => true]);
        $this->assertSame([['identifier' => 'order', 'type' => 'order', 'url' => $pass->publicUrl()]], $this->passJson($pass)['featuredActions']);
        $files = $this->get(route('wallet.apple', $pass->serial))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
        $this->assertNotEmpty($files->getContent());

        // الجهاز يسجّل البطاقة، ثم يحوّلها المطبخ إلى «جاهز» فيصل إشعار APNs وتصير الحالة «جاهز للاستلام»
        $this->postJson("/api/wallet/apple/v1/devices/dev1/registrations/pass.test.pos/{$pass->serial}", ['pushToken' => 'tok1'], ['Authorization' => 'ApplePass '.$pass->auth_token])->assertCreated();
        $pass->forceFill(['google_issued_at' => now()])->save();
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->actingAs($this->owner)->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'preparing'])->assertOk();
        Http::assertNothingSent(); // «قيد التحضير» يعرفها الجهاز، فلا تحديث
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'ready'])->assertOk();
        $this->assertSame('ready', $pass->fresh()->state);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok1');
        // Google: رسالة على شاشة القفل برقم الطلب
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'loyaltyObject/') && $r->method() === 'PATCH'
            && ($r['messages'][0]['body'] ?? null) === 'طلبك رقم '.$order->number.': جاهز للاستلام' && $r['messages'][0]['messageType'] === 'TEXT_AND_NOTIFY');
        $json = $this->passJson($pass);
        $this->assertSame('جاهز للاستلام', $this->stateField($json)['value']);
        $this->assertArrayHasKey('relevantDate', $json);

        // التسليم ينهي البطاقة، ولا يطبع رمزًا في إعادة الطباعة
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'served'])->assertOk();
        $this->assertSame('done', $pass->fresh()->state);
        $this->assertTrue($this->passJson($pass)['voided']);
        $this->assertArrayNotHasKey('relevantDates', $this->passJson($pass)); // تختفي من شاشة القفل
        $this->get(route('invoices.print', [$invoice, 'format' => '80']))->assertOk()->assertDontSee('data-order-pager', false);
        $this->assertSame(1, WalletDevice::count());
    }

    public function test_a_menu_order_receipt_offers_the_pass_and_it_follows_the_order(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1, 'minutes' => 15]]])->assertSessionHasNoErrors();
        auth()->logout();
        $res = $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), ['method' => 'pickup', 'name' => 'شهد', 'phone' => '0530731034', 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertCreated();
        $req = TableRequest::sole();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1');
        $this->get($res->json('receipt'))->assertOk()->assertSee('data-order-wallet', false)->assertSee('أضف إلى Apple Wallet');
        $this->assertSame(0, WalletPass::where('kind', 'order')->count()); // لا تُصدر حتى يضغط الزبون

        $go = $this->get(route('branch.menu.wallet', [$this->register->branch->menuKey(), $req->public_id, 'apple']));
        $pass = WalletPass::where('table_request_id', $req->id)->sole();
        $go->assertRedirect(route('wallet.apple', $pass->serial));
        $this->assertSame('pending', $pass->state);
        $this->assertSame('بانتظار تأكيد المطعم', $this->stateField($this->passJson($pass))['value']);
        $this->assertSame($res->json('receipt'), parse_url(collect($this->passJson($pass)['generic']['backFields'])->firstWhere('key', 'link')['value'], PHP_URL_PATH));

        // القبول يعطيها رقم الطلب، والمطبخ يجهزها
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $this->assertSame('accepted', $pass->fresh()->state);
        $this->assertSame('#'.$order->number, $this->passJson($pass)['generic']['headerFields'][0]['value']);
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'ready'])->assertOk();
        $this->assertSame('ready', $pass->fresh()->state);
        $this->assertSame('جاهز للاستلام', $this->stateField($this->passJson($pass))['value']);
        auth()->logout();
        $this->get($res->json('receipt'))->assertOk()->assertDontSee('data-order-wallet', false); // جاهز: لا حاجة للتنبيه
    }

    public function test_the_merchant_can_turn_the_pager_off(): void
    {
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('data-order-pager-setting', false);
        $this->post(route('restaurant.tables.order-pager'), ['order_pager' => '0'])->assertRedirect()->assertSessionHas('status', 'أُوقف تنبيه جاهزية الطلب في محفظة الجوال.');
        $this->assertFalse($this->owner->establishment->fresh()->settings['order_pager']);
        auth()->logout();
        [$order, $invoice] = $this->takeaway();
        $this->get(route('invoices.print', [$invoice, 'format' => '80']))->assertOk()->assertDontSee('data-order-pager', false);
        $this->assertSame(0, WalletPass::where('kind', 'order')->count());

        // بلا مفاتيح محفظة: لا إعداد ولا رمز
        config(['wallet.apple.certificate' => null, 'wallet.google.issuer_id' => null]);
        $this->get(route('restaurant.tables.index'))->assertOk()->assertDontSee('data-order-pager-setting', false);
    }

    public function test_self_service_dine_in_and_pay_on_pickup_orders_get_the_pager_slip_and_are_called_to_collect(): void
    {
        // طاولات بلا خدمة تقديم: يجلس الزبون ويستلم طلبه بنفسه
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('data-dine-in-pickup-setting', false);
        $this->post(route('restaurant.tables.order-pager'), ['dine_in_pickup' => '1'])->assertRedirect()->assertSessionHas('status', 'الطلب المحلي يستلمه الزبون بنفسه حين يجهز.');
        $est = $this->owner->establishment->fresh();
        $this->assertTrue($est->settings['dine_in_pickup']);
        $this->assertTrue($est->settings['order_pager'] ?? true); // الإعداد الآخر لم يتغير

        // طلب محلي يُدفع بعد الأكل: يصل المطبخ بلا فاتورة، فيُطبع الرمز في قسيمة «رمز التنبيه» وفي الحساب
        $table = DiningTable::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $items = [['product_id' => $this->burger->id, 'quantity' => 1]];
        $res = $this->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $table->id, 'items' => $items, 'total' => 0])->assertSuccessful();
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertSame(route('restaurant.orders.pager', $order), $res->json('order.pager_url'));
        $this->assertFalse(Invoice::where('restaurant_order_id', $order->id)->exists());
        $this->get($res->json('order.pager_url'))->assertOk()->assertSee('data-order-pager', false)->assertSee('#'.$order->number)->assertSee($table->name);
        $this->get(route('restaurant.orders.bill', $order))->assertOk()->assertSee('data-order-pager', false);
        $pass = WalletPass::where('restaurant_order_id', $order->id)->sole();
        $this->assertSame('accepted', $pass->state);
        $pass->forceFill(['google_issued_at' => now()])->save();

        // جاهز: «جاهز للاستلام» لا «يُقدَّم إليك»
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'ready'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'loyaltyObject/') && ($r['messages'][0]['body'] ?? null) === 'طلبك رقم '.$order->number.': جاهز للاستلام');
        $this->assertSame('جاهز للاستلام', $this->stateField($this->passJson($pass))['value']);

        // مع خدمة الطاولات يقدّمه الموظف
        $this->post(route('restaurant.tables.order-pager'), ['dine_in_pickup' => '0'])->assertSessionHas('status', 'الطلب المحلي يُقدَّم إلى الطاولة.');
        $this->assertSame('جاهز ويُقدَّم إليك', $this->stateField($this->passJson($pass))['value']);

        // استلام يُدفع عند الاستلام (بلا طاولات): القسيمة نفسها
        $pickup = $this->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'pickup', 'delivery' => ['phone' => '0530731034'], 'items' => $items, 'total' => 0])->assertSuccessful();
        $this->get($pickup->json('order.pager_url'))->assertOk()->assertSee('data-order-pager', false);

        // التاجر أوقف التنبيه: لا زر ولا قسيمة
        $this->post(route('restaurant.tables.order-pager'), ['order_pager' => '0']);
        $off = $this->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'pickup', 'delivery' => ['phone' => '0530731034'], 'items' => $items, 'total' => 0])->assertSuccessful();
        $this->assertNull($off->json('order.pager_url'));
        $this->get(route('restaurant.orders.pager', $off->json('order.key')))->assertNotFound();
        $this->get(route('restaurant.orders.bill', $off->json('order.key')))->assertOk()->assertDontSee('data-order-pager', false);
    }
}
