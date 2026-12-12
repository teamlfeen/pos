<?php

namespace Tests\Feature;

use App\Models\ApiEvent;
use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\PublicApi\Webhooks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Webhooks الصادرة (TAS-3371، المرحلة 3): الاشتراك والتوقيع، وحدث واحد لكل كائن بعد الحفظ، وإعادة المحاولة والإيقاف، وإدارتها من الواجهة البرمجية */
class PublicApiWebhookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function newKey(array $scopes): string
    {
        $this->actingAs($this->owner)->post(route('developers.keys.store'), ['name' => 'تكامل', 'scopes' => $scopes, 'rate_limit' => 600])->assertSessionHasNoErrors();

        return session('api_key')['value'];
    }

    private function api(string $key, string $method, string $uri, array $data = [])
    {
        if ($method === 'GET' && $data) {
            [$uri, $data] = [$uri.'?'.http_build_query($data), []];
        }
        $headers = ['Authorization' => 'Bearer '.$key, 'Accept-Language' => 'ar'] + ($method === 'POST' ? ['Idempotency-Key' => 'k-'.uniqid('', true)] : []);

        return $this->withHeaders($headers)->json($method, '/api/public/v1'.$uri, $data);
    }

    private function hook(array $events, string $url = 'https://hooks.example.com/lfeen'): ApiWebhook
    {
        $this->actingAs($this->owner)->post(route('developers.webhooks.store'), ['url' => $url, 'events' => $events])->assertSessionHasNoErrors();

        return ApiWebhook::where('establishment_id', $this->owner->establishment_id)->latest('id')->firstOrFail();
    }

    private function sent(string $type): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (HttpRequest $r) => $r->header('Lfeen-Event')[0] === $type)->values()->all();
    }

    public function test_settings_manage_endpoints_and_validate(): void
    {
        $this->actingAs($this->owner)->get(route('developers.webhooks.index'))->assertOk()->assertSee(__('لا نقاط استقبال بعد. أضف رابطًا في نظامك يستقبل الأحداث فور وقوعها، بدل أن يسأل الواجهة البرمجية كل دقيقة.'));
        $this->post(route('developers.webhooks.store'), ['url' => 'https://hooks.example.com/x'])->assertSessionHasErrors('events');
        $this->post(route('developers.webhooks.store'), ['url' => 'نص', 'events' => ['*']])->assertSessionHasErrors('url');
        $this->post(route('developers.webhooks.store'), ['url' => 'https://hooks.example.com/x', 'events' => ['nope.event']])->assertSessionHasErrors('events.0');

        // «كل الأحداث» يغني عن غيره، والسرّ يظهر بعد الإضافة
        $this->post(route('developers.webhooks.store'), ['url' => 'https://hooks.example.com/all', 'events' => ['*', 'order.created']])->assertSessionHasNoErrors();
        $hook = ApiWebhook::latest('id')->firstOrFail();
        $this->assertSame(['*'], $hook->events);
        $this->assertStringStartsWith('whsec_', session('webhook_secret')['value']);
        $this->assertNotSame($hook->secret, $hook->getRawOriginal('secret')); // مشفّر في القاعدة

        $old = $hook->secret;
        $this->post(route('developers.webhooks.rotate', $hook))->assertSessionHas('webhook_secret');
        $this->assertNotSame($old, $hook->refresh()->secret);
        $this->put(route('developers.webhooks.update', $hook), ['url' => 'https://hooks.example.com/orders', 'events' => ['order.created', 'order.updated'], 'description' => 'الطلبات'])->assertSessionHasNoErrors();
        $this->assertSame(['order.created', 'order.updated'], $hook->refresh()->events);
        $this->post(route('developers.webhooks.toggle', $hook));
        $this->assertFalse($hook->refresh()->is_active);
        $this->assertSame('manual', $hook->disabled_reason);
        $this->get(route('developers.webhooks.index'))->assertOk()->assertSee('https://hooks.example.com/orders')->assertSee(__('موقوفة'));
        $this->get(route('developers.deliveries'))->assertOk();

        // منشأة أخرى لا ترى النقطة
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->where('role', 'owner')->firstOrFail();
        $this->actingAs($other)->post(route('developers.webhooks.toggle', $hook))->assertNotFound();
        $this->actingAs($other)->delete(route('developers.webhooks.destroy', $hook))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('developers.webhooks.destroy', $hook));
        $this->assertModelMissing($hook);
    }

    public function test_events_are_signed_and_sent_once_per_object_after_commit(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $hook = $this->hook(['product.created', 'product.updated', 'stock.changed', 'invoice.created']);
        $key = $this->newKey(['products:write', 'sales:write']);

        $p = $this->api($key, 'POST', '/products', ['name' => 'صنف الويب هوك', 'price' => 20, 'type' => 'stock'])->assertCreated()->json();
        $this->assertCount(1, $this->sent('product.created'));
        $this->assertCount(0, $this->sent('product.updated')); // التعديل داخل معاملة الإنشاء جزء منه
        /** @var HttpRequest $r */
        $r = $this->sent('product.created')[0];
        $this->assertSame('https://hooks.example.com/lfeen', $r->url());
        $body = json_decode($r->body(), true);
        $this->assertSame('product.created', $body['type']);
        $this->assertSame($p['id'], $body['data']['object']['id']);
        [$t, $v1] = sscanf($r->header('Lfeen-Signature')[0], 't=%d,v1=%s');
        $this->assertSame(hash_hmac('sha256', $t.'.'.$r->body(), $hook->secret), $v1);
        $this->assertSame($body['id'], $r->header('Lfeen-Event-Id')[0]);
        $this->assertSame('succeeded', ApiWebhookDelivery::where('api_webhook_id', $hook->id)->value('status'));

        $this->api($key, 'PATCH', '/products/'.$p['id'], ['price' => 25])->assertOk();
        $this->assertCount(1, $this->sent('product.updated'));
        $this->assertSame('25.00', json_decode($this->sent('product.updated')[0]->body(), true)['data']['object']['price']);

        // فاتورة بسطرين للصنف نفسه: حدث فاتورة واحد وحدث رصيد واحد للصنف
        $register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')
            ->where('track_serials', false)->where('track_batches', false)->where('price', '>', 0)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register->location_id)->where('quantity', '>=', 5)->pluck('product_id'))->firstOrFail();
        $inv = $this->api($key, 'POST', '/invoices', ['register' => $register->public_id,
            'items' => [['product' => $product->public_id, 'quantity' => 1], ['product' => $product->public_id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 999999]]])->assertCreated()->json();
        $this->assertCount(1, $this->sent('invoice.created'));
        $this->assertSame($inv['id'], json_decode($this->sent('invoice.created')[0]->body(), true)['data']['object']['id']);
        $stock = collect($this->sent('stock.changed'))->map(fn ($r) => json_decode($r->body(), true)['data']['object']['product'])->all();
        $this->assertSame([$product->public_id], $stock);

        // معاملة متراجع عنها لا تُرسل شيئًا، والحدث غير المشترك فيه لا يُسجَّل
        $before = ApiEvent::count();
        try {
            DB::transaction(function () use ($product) {
                $product->update(['name' => 'مؤقت']);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'عميل جديد', 'phone' => '0551112233', 'is_customer' => true]);
        $this->assertSame($before, ApiEvent::count());
    }

    public function test_failures_retry_with_backoff_then_disable_the_endpoint(): void
    {
        $code = 500;
        Http::fake(['hooks.example.com/*' => function () use (&$code) {
            return Http::response($code === 200 ? 'ok' : 'down', $code);
        }]);
        $hook = $this->hook(['*']);
        $key = $this->newKey(['products:write']);
        $this->api($key, 'POST', '/products', ['name' => 'صنف', 'price' => 5, 'type' => 'service'])->assertCreated();

        $d = ApiWebhookDelivery::where('api_webhook_id', $hook->id)->firstOrFail();
        $this->assertSame(['pending', 1, 500, 'http_500'], [$d->status, $d->attempts, $d->response_status, $d->error]);
        $this->assertEqualsWithDelta(now()->addMinute()->getTimestamp(), $d->next_attempt_at->getTimestamp(), 5);
        $this->assertNotNull($hook->refresh()->failing_since);

        // قبل الموعد لا شيء، وبعده محاولة ثانية بموعد 5 دقائق
        $this->artisan('webhooks:retry')->assertSuccessful();
        $this->assertSame(1, $d->refresh()->attempts);
        $this->travel(2)->minutes();
        $this->artisan('webhooks:retry')->assertSuccessful();
        $this->assertSame(2, $d->refresh()->attempts);
        $this->assertEqualsWithDelta(now()->addMinutes(5)->getTimestamp(), $d->next_attempt_at->getTimestamp(), 5);

        for ($i = 0; $i < 6; $i++) {
            $this->travel(11)->hours();
            $this->artisan('webhooks:retry')->assertSuccessful();
        }
        $this->assertSame(['failed', Webhooks::MAX_ATTEMPTS], [$d->refresh()->status, $d->attempts]);
        $this->assertTrue($hook->refresh()->is_active);

        // فشل متواصل 3 أيام يوقف النقطة وينبّه المالك
        $this->travel(2)->days();
        $this->actingAs($this->owner)->post(route('developers.webhooks.test', $hook))->assertSessionHas('error');
        $this->assertFalse($hook->refresh()->is_active);
        $this->assertSame('failing', $hook->disabled_reason);
        $this->assertSame(1, $this->owner->notifications()->get()->where('data.kind', 'webhook_disabled')->count());

        // الموقوفة لا تستقبل أحداثًا جديدة، والإعادة اليدوية تصل بعد الإصلاح وتعيدها سليمة عند التفعيل
        $events = ApiEvent::count();
        $this->api($key, 'POST', '/products', ['name' => 'صنف آخر', 'price' => 5, 'type' => 'service'])->assertCreated();
        $this->assertSame($events, ApiEvent::count());
        $code = 200;
        $this->post(route('developers.deliveries.resend', $d))->assertSessionHas('status');
        $this->assertSame('succeeded', ApiWebhookDelivery::where('api_webhook_id', $hook->id)->latest('id')->value('status'));
        $this->post(route('developers.webhooks.toggle', $hook));
        $this->assertTrue($hook->refresh()->is_active);
        $this->assertNull($hook->failing_since);
        $this->get(route('developers.deliveries', ['status' => 'failed']))->assertOk()->assertSee($d->event->public_id);
    }

    public function test_orders_send_created_then_status_changes_only_to_their_store(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $hook = $this->hook(['order.created', 'order.updated']);
        $other = Establishment::whereKeyNot($this->owner->establishment_id)->firstOrFail();
        ApiWebhook::create(['establishment_id' => $other->id, 'url' => 'https://other.example.com/h', 'events' => ['*'], 'secret' => ApiWebhook::newSecret()]);
        Webhooks::forget();

        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'wh-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('is_active', true)->where('has_variants', false)->where('price', '>', 0)->firstOrFail();
        $key = $this->newKey(['orders:write']);
        $o = $this->api($key, 'POST', '/orders', ['external_id' => 'WH-1', 'customer_name' => 'سارة', 'customer_phone' => '0551234567', 'fulfilment' => 'pickup', 'paid' => true,
            'items' => [['product' => $product->public_id, 'quantity' => 1, 'price' => 10]]])->assertCreated()->json();
        $this->api($key, 'POST', '/orders/'.$o['id'].'/cancel', ['reason' => 'أُلغي'])->assertOk();

        $this->assertCount(1, $this->sent('order.created'));
        $upd = json_decode($this->sent('order.updated')[0]->body(), true);
        $this->assertSame(['cancelled', 'new'], [$upd['data']['object']['status'], $upd['data']['previous_attributes']['status']]);
        $this->assertSame(0, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'other.example.com'))->count());
        $this->assertSame(2, ApiWebhookDelivery::where('api_webhook_id', $hook->id)->where('status', 'succeeded')->count());
    }

    public function test_api_manages_endpoints_and_lists_events(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $read = $this->newKey(['products:read']);
        $this->api($read, 'GET', '/webhooks')->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $key = $this->newKey(['webhooks:write', 'products:write']);

        $this->api($key, 'POST', '/webhooks', ['url' => 'https://hooks.example.com/api'])->assertStatus(422)->assertJsonPath('error.param', 'events');
        $h = $this->api($key, 'POST', '/webhooks', ['url' => 'https://hooks.example.com/api', 'events' => ['product.created']])->assertCreated()
            ->assertJsonPath('object', 'webhook_endpoint')->assertJsonPath('status', 'enabled')->json();
        $this->assertStringStartsWith('whsec_', $h['secret']);
        $this->api($key, 'GET', '/webhooks/'.$h['id'])->assertOk()->assertJsonMissingPath('secret');
        $this->api($key, 'GET', '/webhooks')->assertOk()->assertJsonPath('data.0.id', $h['id']);

        $this->api($key, 'POST', '/products', ['name' => 'من الواجهة', 'price' => 3, 'type' => 'service'])->assertCreated();
        $ev = $this->api($key, 'GET', '/events', ['type' => 'product.created'])->assertOk()->assertJsonPath('data.0.type', 'product.created')->json('data.0');
        $this->api($key, 'GET', '/events/'.$ev['id'])->assertOk()->assertJsonPath('data.object.name', 'من الواجهة');
        $this->api($key, 'GET', '/events/nope')->assertNotFound();

        $this->api($key, 'PATCH', '/webhooks/'.$h['id'], ['status' => 'disabled', 'events' => ['*']])->assertOk()->assertJsonPath('status', 'disabled')->assertJsonPath('events.0', '*');
        $this->api($key, 'DELETE', '/webhooks/'.$h['id'])->assertOk()->assertJsonPath('deleted', true);
        $this->api($key, 'GET', '/webhooks/'.$h['id'])->assertNotFound();
    }
}
