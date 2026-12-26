<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\RestaurantOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** تطبيقات توصيل الأكل (TAS-3065): الاستقبال عبر Deliverect والربط المباشر، والقبول والمطبخ والجاهزية والفاتورة والإيقاف والتسوية والتقرير */
class DeliveryAppsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    private bool $tokenFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم التوصيل', 'owner_name' => 'سالم', 'email' => 'chef@delivery.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        auth()->logout();
        $this->owner = User::where('email', 'chef@delivery.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first(), Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'J1'])->first()];
        Http::fake(fn (HttpRequest $r) => str_ends_with($r->url(), '/oauth/token')
            ? ($this->tokenFails ? Http::response(['error' => 'unauthorized'], 401) : Http::response(['access_token' => 'tok', 'expires_at' => now()->addDay()->timestamp]))
            : Http::response(['ok' => true]));
    }

    private function channel(array $over = []): DeliveryChannel
    {
        $this->actingAs($this->owner)->post(route('restaurant.delivery-apps.store'), $over + [
            'branch_id' => $this->register->branch_id, 'platform' => 'hungerstation', 'connector' => 'deliverect', 'store_ref' => 'CL-HS-1',
            'client_id' => 'cid', 'client_secret' => 'Zq9-client-secret', 'account_id' => 'acc-1', 'location_id' => 'loc-1',
            'commission_rate' => 20, 'prep_minutes' => 15, 'auto_accept' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('restaurant.delivery-apps.index'));

        return DeliveryChannel::where(['establishment_id' => $this->owner->establishment_id, 'platform' => $over['platform'] ?? 'hungerstation'])->firstOrFail();
    }

    /** طلب Deliverect بالمبالغ بالهللات، موقّعًا بقيمة channelLink (بيئة الاختبار) */
    private function deliverect(DeliveryChannel $c, array $over = []): TestResponse
    {
        $body = json_encode(array_replace_recursive([
            '_id' => 'dlv-1001', 'channelOrderId' => 'HS-998877', 'channelOrderDisplayId' => 'A12', 'channelLink' => $c->store_ref, 'location' => 'loc-1', 'status' => 10,
            'customer' => ['name' => 'نورة', 'phoneNumber' => '+966500000001'], 'deliveryAddress' => ['street' => 'حي الملقا', 'city' => 'الرياض'],
            'note' => 'بدون بصل', 'orderIsAlreadyPaid' => true, 'decimalDigits' => 2, 'preparationTime' => 12,
            'items' => [
                ['plu' => 'B1', 'name' => 'Beef burger', 'price' => 3000, 'quantity' => 2, 'subItems' => [['plu' => 'X1', 'name' => 'جبن إضافي', 'price' => 300, 'quantity' => 1]]],
                ['plu' => 'J1', 'name' => 'Orange juice', 'price' => 1000, 'quantity' => 1],
            ],
            'discounts' => [['amountRestaurant' => 600, 'amountChannel' => 400]],
            'deliveryCost' => 0, 'payment' => ['amount' => 6600, 'type' => 0],
        ], $over), JSON_UNESCAPED_UNICODE);

        return $this->call('POST', route('delivery.webhook', $c->webhook_token), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SERVER_AUTHORIZATION_HMAC_SHA256' => hash_hmac('sha256', $body, $c->credential('hmac_secret') ?? $c->store_ref),
        ], $body);
    }

    private function sent(string $path): array
    {
        return Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), $path))->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    public function test_a_platform_account_gets_its_receivable_account_and_a_secret_webhook(): void
    {
        $c = $this->channel();
        $this->assertSame('delivery', $c->account->type);
        $this->assertSame('مستحقات هنقرستيشن', $c->account->name);
        $this->assertSame(48, strlen($c->webhook_token));
        $this->actingAs($this->owner)->get(route('restaurant.delivery-apps.index'))->assertOk()->assertSee($c->webhookUrl())->assertDontSee('Zq9-client-secret');
        // منصة واحدة لكل فرع
        $this->actingAs($this->owner)->post(route('restaurant.delivery-apps.store'), ['branch_id' => $this->register->branch_id, 'platform' => 'hungerstation', 'connector' => 'direct', 'prep_minutes' => 10])
            ->assertSessionHasErrors('platform');
    }

    public function test_deliverect_orders_are_verified_mapped_and_deduplicated(): void
    {
        $c = $this->channel();
        $this->call('POST', route('delivery.webhook', $c->webhook_token), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SERVER_AUTHORIZATION_HMAC_SHA256' => 'bad'], '{"_id":"x"}')->assertStatus(401);
        $this->postJson(route('delivery.webhook', str_repeat('a', 48)), [])->assertNotFound();

        $this->deliverect($c)->assertOk()->assertJsonPath('status', 'new');
        $this->deliverect($c)->assertOk();
        $order = DeliveryOrder::sole();
        $this->assertSame(['A12', 'نورة', 'new'], [$order->display_id, $order->customer_name, $order->status]);
        $this->assertSame([$this->burger->id, $this->juice->id], array_column($order->items, 'product_id'));
        $this->assertEquals(33.0, $order->items[0]['price']); // البرجر 30 + الجبن 3
        $this->assertStringContainsString('جبن إضافي', $order->items[0]['remark']);
        $this->assertEquals([76.0, 6.0, 66.0], [(float) $order->subtotal, (float) $order->discount, (float) $order->total]); // خصم المنصة 4 لا يتحمله المطعم
        $this->assertNotNull($c->fresh()->last_order_at);
    }

    public function test_accepting_sends_to_the_kitchen_and_the_platform_and_the_kitchen_marks_it_ready(): void
    {
        $c = $this->channel();
        $this->deliverect($c);
        $order = DeliveryOrder::sole();
        $this->actingAs($this->owner)->get(route('restaurant.delivery.index'))->assertOk()->assertSee('A12')->assertSee('هنقرستيشن');

        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order), ['minutes' => 20])->assertRedirect()->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('accepted', $order->status);
        $restaurant = RestaurantOrder::findOrFail($order->restaurant_order_id);
        $this->assertSame(['delivery', 'open'], [$restaurant->service, $restaurant->status]);
        $this->assertStringContainsString('هنقرستيشن #A12', $restaurant->notes);
        $ticket = KitchenTicket::where('restaurant_order_id', $restaurant->id)->sole();
        $this->assertCount(2, $ticket->items);
        $this->assertSame([20], array_column($this->sent('/orderStatus/dlv-1001'), 'status'));
        $this->assertSame('loc-1', $c->credential('location_id'));
        // لا يظهر في «الطاولات» في نقطة البيع
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()->assertJsonCount(0, 'orders');

        app(RestaurantOrders::class)->advance($ticket, 'ready', $this->owner);
        $this->assertSame('ready', $order->fresh()->status);
        $this->assertSame([20, 70], array_column($this->sent('/orderStatus/dlv-1001'), 'status'));
    }

    public function test_pickup_invoices_on_the_platform_account_and_closes_the_kitchen_order(): void
    {
        $c = $this->channel();
        $this->deliverect($c);
        $order = DeliveryOrder::sole();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order))->assertRedirect();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.ready', $order))->assertRedirect();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.complete', $order), ['cash_register_id' => $this->register->id])->assertRedirect()->assertSessionHas('status');

        $order->refresh();
        $invoice = Invoice::with('payments')->findOrFail($order->invoice_id);
        $this->assertSame('completed', $order->status);
        $this->assertEquals(70.0, (float) $invoice->total); // 76 ناقص خصم المطعم 6
        $this->assertEquals(6.0, (float) $invoice->discount);
        $this->assertSame([$c->financial_account_id], $invoice->payments->pluck('financial_account_id')->all());
        $this->assertEquals(70.0, (float) FinancialAccount::find($c->financial_account_id)->balance);
        $this->assertSame('paid', RestaurantOrder::find($order->restaurant_order_id)->status);
        $this->assertSame('hungerstation', $invoice->meta['delivery']['platform']);
        $this->assertSame([20, 70, 90], array_column($this->sent('/orderStatus/dlv-1001'), 'status'));
        // لا يُستلم مرتين
        $this->actingAs($this->owner)->post(route('restaurant.delivery.complete', $order), ['cash_register_id' => $this->register->id])->assertSessionHasErrors('status');
    }

    public function test_platform_cancellation_and_branch_rejection(): void
    {
        $c = $this->channel();
        $this->deliverect($c);
        $this->deliverect($c, ['status' => 100])->assertOk();
        $this->assertSame('cancelled', DeliveryOrder::sole()->status);

        // ألغته المنصة بعد القبول: يُلغى طلب المطبخ
        $this->deliverect($c, ['_id' => 'dlv-2', 'channelOrderDisplayId' => 'B7']);
        $second = DeliveryOrder::where('external_id', 'dlv-2')->sole();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $second))->assertRedirect();
        $this->deliverect($c, ['_id' => 'dlv-2', 'status' => 100]);
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertSame('cancelled', RestaurantOrder::find($second->fresh()->restaurant_order_id)->status);

        $this->deliverect($c, ['_id' => 'dlv-3', 'channelOrderDisplayId' => 'C9']);
        $third = DeliveryOrder::where('external_id', 'dlv-3')->sole();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.reject', $third), ['reason' => 'المطعم مشغول'])->assertRedirect();
        $this->assertSame(['rejected', 'المطعم مشغول'], [$third->fresh()->status, $third->fresh()->reason]);
        $this->assertSame([['status' => 110, 'reason' => 'المطعم مشغول']], array_map(fn ($b) => array_intersect_key($b, ['status' => 1, 'reason' => 1]), $this->sent('/orderStatus/dlv-3')));
    }

    public function test_unknown_items_wait_for_a_link_that_applies_to_later_orders(): void
    {
        $c = $this->channel();
        $this->deliverect($c, ['items' => [1 => ['plu' => 'HS-JUICE', 'name' => 'Fresh orange']]]);
        $order = DeliveryOrder::sole();
        $this->assertEquals([['external_id' => 'HS-JUICE', 'name' => 'Fresh orange']], array_map(fn ($i) => array_intersect_key($i, ['external_id' => 1, 'name' => 1]), $order->unmapped()));
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order))->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->post(route('restaurant.delivery.link', $order), ['ref' => 'HS-JUICE', 'product_id' => $this->juice->id])->assertRedirect();
        $this->assertSame([], $order->fresh()->unmapped());
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order))->assertSessionHasNoErrors();
        $this->deliverect($c, ['_id' => 'dlv-9', 'items' => [1 => ['plu' => 'HS-JUICE', 'name' => 'Fresh orange']]]);
        $this->assertSame([], DeliveryOrder::where('external_id', 'dlv-9')->sole()->unmapped());
    }

    public function test_direct_connection_signs_both_ways_and_can_auto_accept(): void
    {
        $c = $this->channel(['platform' => 'ninja', 'connector' => 'direct', 'store_ref' => 'N-55', 'callback_url' => 'https://partner.ninja.test/pos', 'auto_accept' => 1]);
        $secret = $c->credential('secret');
        $this->assertSame(40, strlen($secret));
        $body = json_encode(['event' => 'order.created', 'order' => ['id' => 'nj-1', 'number' => '5521', 'customer' => ['name' => 'خالد'],
            'items' => [['sku' => 'B1', 'name' => 'برجر', 'quantity' => 1, 'price' => 32]], 'delivery_fee' => 0, 'total' => 32, 'paid' => true]], JSON_UNESCAPED_UNICODE);
        $post = fn ($sig) => $this->call('POST', route('delivery.webhook', $c->webhook_token), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_LFEEN_SIGNATURE' => $sig], $body);
        $post('wrong')->assertStatus(401);
        $post(hash_hmac('sha256', $body, $secret))->assertOk()->assertJsonPath('status', 'accepted');
        // التوقيع بالترويسة القديمة X-Sabeel-Signature ما زال مقبولًا للربط القائم (TAS-3096)
        $this->call('POST', route('delivery.webhook', $c->webhook_token), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SABEEL_SIGNATURE' => hash_hmac('sha256', $body, $secret)], $body)->assertOk();

        $this->assertNotNull(DeliveryOrder::sole()->restaurant_order_id);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://partner.ninja.test/pos' && $r['event'] === 'order.status' && $r['status'] === 'accepted'
            && $r->header('X-Lfeen-Signature')[0] === hash_hmac('sha256', $r->body(), $secret));
    }

    public function test_sold_out_and_pause_reach_every_platform_of_the_branch(): void
    {
        $c = $this->channel();
        $this->actingAs($this->owner)->postJson(route('restaurant.sold-out'), ['register' => $this->register->id, 'product_id' => $this->burger->id, 'sold_out' => true])->assertOk();
        $snooze = $this->sent('/products/snoozeByPlus');
        $this->assertSame([['B1']], array_column($snooze, 'plus'));
        $this->assertSame(['acc-1', 'loc-1'], [$snooze[0]['account'], $snooze[0]['location']]);

        $this->actingAs($this->owner)->post(route('restaurant.delivery.pause', ['branch' => $this->register->branch_id]), ['minutes' => 30])->assertRedirect()->assertSessionHas('status');
        $this->assertTrue($c->fresh()->paused());
        $this->actingAs($this->owner)->post(route('restaurant.delivery.pause', ['branch' => $this->register->branch_id]), ['minutes' => 0])->assertRedirect();
        $this->assertFalse($c->fresh()->paused());
        $this->assertSame([false, true], array_column($this->sent('/updateStoreStatus/loc-1'), 'isActive'));
        $this->assertSame(['CL-HS-1'], $this->sent('/updateStoreStatus/loc-1')[0]['channelLinks']);
    }

    public function test_platform_errors_are_recorded_without_blocking_the_branch(): void
    {
        $c = $this->channel();
        $this->tokenFails = true;
        $this->deliverect($c);
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', DeliveryOrder::sole()))->assertRedirect()->assertSessionHas('warning');
        $this->assertSame('accepted', DeliveryOrder::sole()->status);
        $this->assertNotNull(DeliveryOrder::sole()->sync_error);
        $this->assertStringContainsString('401', (string) $c->fresh()->last_error);
    }

    public function test_settlement_moves_the_net_to_the_bank_and_books_the_commission_and_the_report_groups_by_platform(): void
    {
        $c = $this->channel();
        $this->deliverect($c);
        $order = DeliveryOrder::sole();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order));
        $this->actingAs($this->owner)->post(route('restaurant.delivery.complete', $order), ['cash_register_id' => $this->register->id]);
        $bank = FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'bank', 'name' => 'بنك الاختبار', 'is_active' => true]);

        $this->actingAs($this->owner)->post(route('restaurant.delivery-apps.settle', $c), ['to_account_id' => $bank->id, 'amount' => 56, 'commission' => 14, 'reference' => 'ST-1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0.0, (float) $c->account->fresh()->balance);
        $this->assertEquals(56.0, (float) $bank->fresh()->balance);

        $this->actingAs($this->owner)->get(route('restaurant.delivery.index'))->assertOk()->assertSee('المبيعات حسب المنصة')->assertSee('56.00'); // 70 ناقص عمولة 20%
    }

    public function test_other_establishments_cannot_touch_the_orders(): void
    {
        $c = $this->channel();
        $this->deliverect($c);
        $order = DeliveryOrder::sole();
        auth()->logout();
        $this->signupStore([
            'store_name' => 'مطعم آخر', 'owner_name' => 'فهد', 'email' => 'other@delivery.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        auth()->logout();
        $other = User::where('email', 'other@delivery.test')->first();
        $this->actingAs($other)->post(route('restaurant.delivery.accept', $order))->assertNotFound();
        $this->actingAs($other)->put(route('restaurant.delivery-apps.update', $c), ['branch_id' => $c->branch_id, 'platform' => 'jahez', 'connector' => 'direct', 'prep_minutes' => 5])->assertNotFound();
        $this->assertSame('new', $order->fresh()->status);
    }

    public function test_ready_cancel_and_reject_read_the_locked_order_so_a_racing_pickup_is_not_invoiced_twice(): void
    {
        $apps = app(\App\Delivery\DeliveryApps::class);
        $c = $this->channel();
        $this->deliverect($c);
        $order = DeliveryOrder::sole();
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $order))->assertRedirect();
        // المطبخ أنهى الطلب والكاشير سلّمه في اللحظة نفسها (BUG-4339): نسخة المطبخ قديمة «مقبول»
        $stale = DeliveryOrder::find($order->id);
        $this->actingAs($this->owner)->post(route('restaurant.delivery.complete', $order), ['cash_register_id' => $this->register->id])->assertSessionHas('status');
        foreach ([fn () => $apps->ready($stale), fn () => $apps->cancel($stale, $this->owner, 'نفد صنف')] as $race) {
            try {
                $race();
                $this->fail('تغيّرت حالة طلب مفوتر');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }
        $this->assertSame('completed', $order->fresh()->status);
        $this->actingAs($this->owner)->post(route('restaurant.delivery.complete', $order), ['cash_register_id' => $this->register->id])->assertSessionHasErrors('status');
        $this->assertSame(1, Invoice::where('meta->delivery->order', $order->display_id)->count());

        // رفض بنسخة قديمة «جديد» بعد أن قُبل الطلب: يبقى مقبولًا وطلب المطبخ مفتوحًا
        $this->deliverect($c, ['_id' => 'dlv-2', 'channelOrderDisplayId' => 'B7']);
        $second = DeliveryOrder::where('external_id', 'dlv-2')->sole();
        $old = DeliveryOrder::find($second->id);
        $this->actingAs($this->owner)->post(route('restaurant.delivery.accept', $second))->assertRedirect();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $apps->reject($old, $this->owner, 'مشغول');
        } finally {
            $this->assertSame('accepted', $second->fresh()->status);
            $this->assertSame('open', RestaurantOrder::find($second->fresh()->restaurant_order_id)->status);
        }
    }
}
