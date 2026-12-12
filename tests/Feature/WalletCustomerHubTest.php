<?php

namespace Tests\Feature;

use App\Jobs\RefreshWalletPass;
use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\GiftCardService;
use App\Wallet\ApplePass;
use App\Wallet\CardDesign;
use App\Wallet\CustomerHub;
use App\Wallet\GoogleWallet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * بطاقة العميل مركز خدمة (TAS-3364): آخر طلب وحالته، ورصيد بطاقات الهدية، وروابط الخدمة، والتحديث الفوري مع رسالة شاشة القفل،
 * وإنهاء بطاقة الرصيد عند نفادها، وعرض البطاقة للعميل من حسابه والفاتورة ورابط الدفع، وإعدادات التاجر.
 */
class WalletCustomerHubTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    private OnlineStore $store;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $this->owner->establishment;
        $this->customer = Party::where(['establishment_id' => $est->id, 'is_customer' => true])->whereNotNull('phone')->orderBy('id')->firstOrFail();
        $this->store = OnlineStore::where('establishment_id', $est->id)->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);

        // شهادة موقّعة ذاتيًا ومفتاح Google للتجربة (كما في WalletPassTest)
        $this->dir = sys_get_temp_dir().'/wallet-hub-'.uniqid();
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
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function order(string $status = 'new', array $extra = []): OnlineOrder
    {
        return OnlineOrder::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id,
            'location_id' => $this->store->location_id, 'party_id' => $this->customer->id, 'number' => 'W-'.random_int(1000, 9999), 'customer_name' => $this->customer->name,
            'customer_phone' => $this->customer->phone, 'fulfilment' => 'delivery', 'status' => $status, 'subtotal' => 50, 'total' => 50, ...$extra]);
    }

    private function design(array $d): void
    {
        $est = $this->owner->establishment->fresh();
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['card'] = CardDesign::normalize(array_replace(CardDesign::for($est), $d));
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    public function test_the_card_shows_the_last_order_with_its_status_balance_cards_and_service_links(): void
    {
        $order = $this->order('accepted');
        $card = app(GiftCardService::class)->issueFromPoints($this->owner->establishment, $this->customer, 120, $this->owner, 'تجربة');
        $pass = WalletPass::for($this->customer);
        $c = $pass->content();

        $this->assertSame('قيد التجهيز · '.CustomerHub::isolate('#'.$order->number), $c['order']['text']);
        $this->assertSame(['order', 'قيد التجهيز · '.CustomerHub::isolate('#'.$order->number)], [$c['entries']['header'][0]['field'], $c['entries']['header'][0]['value']]);
        $cards = collect($c['entries'])->flatten(1)->firstWhere('field', 'cards');
        $this->assertSame(120.0, (float) $cards['value']);
        $this->assertSame(['track', 'order_contact', 'my_orders', 'card_'.$card->id], array_column($c['links'], 'key'));

        // Apple: حقل الطلب برسالة تغيّر لشاشة القفل، وروابط الخدمة في الخلف
        $json = ApplePass::json($pass);
        $field = collect($json['storeCard']['headerFields'])->firstWhere('key', 'order');
        $this->assertSame(['قيد التجهيز · '.CustomerHub::isolate('#'.$order->number), 'طلبك %@'], [$field['value'], $field['changeMessage']]);
        $back = array_column($json['storeCard']['backFields'], 'key');
        foreach (['l_track', 'l_order_contact', 'l_my_orders', 'l_card_'.$card->id] as $k) {
            $this->assertContains($k, $back);
        }
        // Google: الطلب بجانب النقاط، والروابط في وحدة الروابط
        $o = GoogleWallet::objectBody($pass);
        $this->assertSame('قيد التجهيز · '.CustomerHub::isolate('#'.$order->number), $o['secondaryLoyaltyPoints']['balance']['string']);
        $this->assertContains('l_track', array_column($o['linksModuleData']['uris'], 'id'));

        // الصفحة العامة: صندوق الطلب وزر التتبّع وقائمة الروابط
        $this->get($pass->publicUrl())->assertOk()->assertSee('data-order', false)->assertSee('قيد التجهيز')->assertSee('تتبّع الطلب')->assertSee('طلباتي')->assertSee('رصيد استرجاع');

        // المكتمل الموصَّل «سُلّم» ويبقى أسبوعين، ثم يختفي ولا يُعرض طلب قديم
        $order->update(['status' => 'completed']);
        $this->assertSame('سُلّم · '.CustomerHub::isolate('#'.$order->number), $pass->fresh()->content()['order']['text']);
        $this->travel(15)->days();
        $this->assertNull($pass->fresh()->content()['order']);
        // الطلب الذي لم يُدفع بعد لا يظهر
        $this->order('pending_payment');
        $this->assertNull($pass->fresh()->content()['order']);
    }

    public function test_order_status_and_balance_changes_refresh_the_card_with_a_lock_screen_message(): void
    {
        $pass = WalletPass::for($this->customer);
        Queue::fake();
        $order = $this->order('pending_payment');
        Queue::assertNotPushed(RefreshWalletPass::class);
        $order->update(['status' => 'new']);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $pass->id && $j->notice === 'طلبك '.CustomerHub::isolate('#'.$order->number).': جديد');
        $order->update(['status' => 'ready']);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->notice === 'طلبك '.CustomerHub::isolate('#'.$order->number).': جاهز');
        $order->update(['status' => 'out_for_delivery']);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->notice === 'طلبك '.CustomerHub::isolate('#'.$order->number).': مع المندوب');

        // الرصيد: بطاقة رصيد جديدة للعميل، ورصيده الدائن لدى المتجر
        Queue::fake();
        app(GiftCardService::class)->issueFromPoints($this->owner->establishment, $this->customer, 30, $this->owner, 'تجربة');
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $pass->id && $j->notice === null);
        Queue::fake();
        $this->customer->fresh()->update(['balance' => -25]);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $pass->id);

        // إيقاف الإشعار من الإعدادات: يتحدث بلا رسالة، ولا changeMessage في Apple
        $this->design(['notify' => false]);
        Queue::fake();
        $order->update(['status' => 'completed']);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->notice === null);
        $this->assertArrayNotHasKey('changeMessage', collect(ApplePass::json($pass->fresh())['storeCard']['headerFields'])->firstWhere('key', 'order'));
    }

    public function test_the_refresh_pushes_apple_devices_and_sends_a_google_notification_message(): void
    {
        Http::fake([
            'apns.test/*' => Http::response('', 200),
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
            'wallet.test/*' => Http::response(['id' => 'x']),
        ]);
        $pass = WalletPass::for($this->customer);
        $pass->devices()->create(['device_id' => 'dev1', 'push_token' => 'tok1']);
        GoogleWallet::saveUrl($pass);
        $order = $this->order('new');
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        $order->update(['status' => 'ready']);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok1');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/loyaltyObject/'.GoogleWallet::objectId($pass))
            && $r['messages'][0]['messageType'] === 'TEXT_AND_NOTIFY' && $r['messages'][0]['body'] === 'طلبك '.CustomerHub::isolate('#'.$order->number).': جاهز'
            && $r['secondaryLoyaltyPoints']['balance']['string'] === 'جاهز · '.CustomerHub::isolate('#'.$order->number));
    }

    public function test_a_depleted_balance_card_is_completed_in_google_and_voided_and_expired_in_apple(): void
    {
        $card = app(GiftCardService::class)->issueFromPoints($this->owner->establishment, $this->customer, 50, $this->owner, 'رصيد مسترجع');
        $pass = WalletPass::for($card);
        $this->assertSame('ACTIVE', GoogleWallet::objectBody($pass)['state']);
        $json = ApplePass::json($pass);
        $this->assertArrayNotHasKey('voided', $json);

        Queue::fake();
        GiftCard::whereKey($card->id)->first()->update(['balance' => 0, 'status' => 'redeemed']);
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $pass->id);
        $pass = $pass->fresh();
        $this->assertSame('COMPLETED', GoogleWallet::objectBody($pass)['state']);
        $json = ApplePass::json($pass);
        $this->assertTrue($json['voided']);
        $this->assertNotNull($json['expirationDate']);
        // وتختفي من روابط بطاقة العميل ورصيد بطاقاته
        $member = WalletPass::for($this->customer)->content();
        $this->assertNotContains('card_'.$card->id, array_column($member['links'], 'key'));

        // الملغاة INACTIVE، والمنتهية EXPIRED
        $other = app(GiftCardService::class)->issueFromPoints($this->owner->establishment, $this->customer, 20, $this->owner, 'x');
        $other->update(['status' => 'cancelled']);
        $this->assertSame('INACTIVE', GoogleWallet::objectBody(WalletPass::for($other->fresh()))['state']);
        $other->update(['status' => 'active', 'expires_on' => now()->subDay()->toDateString()]);
        $this->assertSame('EXPIRED', GoogleWallet::objectBody(WalletPass::for($other->fresh()))['state']);
    }

    public function test_customers_can_add_the_card_from_their_store_account_and_the_invoice(): void
    {
        $session = ['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id];
        $url = WalletPass::for($this->customer)->publicUrl();
        $this->withSession($session)->get(route('store.orders', $this->store->slug))->assertOk()->assertSee('بطاقتي في المحفظة')->assertSee($url, false);

        // فاتورة بيع للعميل من نقطة البيع
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->firstOrFail();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $this->customer->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => round((float) $product->price, 2) + 100]],
        ])->assertCreated()->json('id');
        auth()->logout();
        $invoice = Invoice::findOrFail($id);
        $this->assertSame($this->customer->id, $invoice->party_id);
        // وآخر فاتورة في روابط البطاقة
        $this->assertContains('invoice', array_column(WalletPass::for($this->customer)->content()['links'], 'key'));
        $this->get(route('invoices.public', $invoice->public_token))->assertOk()->assertSee('data-wallet-offer', false)->assertSee($url, false);

        // الإيقاف من الإعدادات يخفيها، والعميل النقدي بلا بطاقة
        $this->design(['offer' => false]);
        $this->assertNull(WalletPass::offerUrl($this->customer->fresh()));
        $this->withSession($session)->get(route('store.orders', $this->store->slug))->assertOk()->assertDontSee('بطاقتي في المحفظة');
        $this->get(route('invoices.public', $invoice->public_token))->assertOk()->assertDontSee('data-wallet-offer', false);
        $this->assertNull(WalletPass::offerUrl(null));
    }

    public function test_merchant_settings_toggle_links_notifications_and_the_offer(): void
    {
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->assertSee('خدمة العميل في البطاقة')->assertSee('آخر طلب وحالته');
        $this->actingAs($this->owner)->put(route('loyalty.card.update'), ['template' => 'brand', 'strip' => 'pattern', 'fields' => ['points', 'order'], 'links_set' => 1, 'notify' => 1])
            ->assertRedirect(route('loyalty.card'));
        $d = CardDesign::for($this->owner->establishment->fresh());
        $this->assertSame([['points', 'order'], false, true, false], [$d['fields'], $d['links'], $d['notify'], $d['offer']]);
        $this->order('ready');
        $c = WalletPass::for($this->customer)->content();
        $this->assertSame([], $c['links']);
        $this->assertNotNull($c['order']);
        // بلا حقل الطلب ولا الروابط لا يُستعلم عن الطلب
        $this->design(['fields' => ['points'], 'links' => false]);
        $this->assertNull(WalletPass::for($this->customer)->content()['order']);
    }
}
