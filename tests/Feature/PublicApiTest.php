<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** الواجهة البرمجية العامة، المرحلة 1 (TAS-3371): المفاتيح والنطاقات والحدود والسجل، والأخطاء الموحدة والترقيم وIdempotency-Key، والمنتجات والتصنيفات */
class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function newKey(array $scopes = ['products:write'], array $extra = []): string
    {
        $this->actingAs($this->owner)->post(route('developers.keys.store'), ['name' => 'نظام المحاسبة', 'scopes' => $scopes, 'rate_limit' => 120] + $extra)
            ->assertSessionHasNoErrors()->assertSessionHas('api_key');

        return session('api_key')['value'];
    }

    private function api(string $key, string $method, string $uri, array $data = [], array $headers = [])
    {
        if ($method === 'GET' && $data) {
            [$uri, $data] = [$uri.'?'.http_build_query($data), []];
        }

        return $this->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept-Language' => 'ar'] + $headers)->json($method, '/api/public/v1'.$uri, $data);
    }

    public function test_key_is_shown_once_stored_hashed_and_managed_from_settings(): void
    {
        $key = $this->newKey(['products:write']);
        $this->assertMatchesRegularExpression('/^lf_live_[A-Za-z0-9]{40}$/', $key);
        $row = ApiKey::sole();
        $this->assertSame(hash('sha256', $key), $row->key_hash);
        $this->assertSame(['products:read', 'products:write'], $row->scopes); // الكتابة تتضمن القراءة
        $this->get(route('developers.index'))->assertOk()->assertSee('نظام المحاسبة')->assertSee($row->key_hint)->assertSee($key);
        $this->get(route('developers.index'))->assertOk()->assertDontSee($key); // يُعرض مرة واحدة

        $this->post(route('developers.keys.store'), ['name' => 'x', 'scopes' => ['admin:all'], 'rate_limit' => 120])->assertSessionHasErrors('scopes.0');
        $this->post(route('developers.keys.store'), ['name' => 'x', 'scopes' => ['products:read'], 'rate_limit' => 120, 'allowed_ips' => '10.0.0.300'])->assertSessionHasErrors('allowed_ips');

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        if ($cashier) {
            $this->actingAs($cashier)->get(route('developers.index'))->assertForbidden();
        }
    }

    public function test_me_headers_errors_and_request_log(): void
    {
        $key = $this->newKey(['products:read']);
        $res = $this->api($key, 'GET', '/me')->assertOk()
            ->assertJsonPath('object', 'account')->assertJsonPath('key.scopes', ['products:read'])->assertJsonPath('key.rate_limit', 120)
            ->assertHeader('X-RateLimit-Limit', '120')->assertHeader('X-RateLimit-Remaining', '119');
        $rid = $res->headers->get('X-Request-Id');
        $this->assertStringStartsWith('req_', $rid);

        $this->withHeaders(['Authorization' => 'Bearer lf_live_wrong'])->getJson('/api/public/v1/me')->assertStatus(401)
            ->assertJsonPath('error.type', 'authentication_error')->assertJsonPath('error.code', 'invalid_api_key')->assertHeader('X-Request-Id');
        $this->api($key, 'GET', '/products/nope0000000000000000')->assertNotFound()->assertJsonPath('error.code', 'resource_missing');
        $this->api($key, 'GET', '/nowhere')->assertNotFound()->assertJsonPath('error.type', 'invalid_request_error');
        $this->api($key, 'POST', '/products', ['name' => 'x', 'price' => 1], ['Idempotency-Key' => 'a1'])->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope')->assertJsonPath('error.required_scope', 'products:write');

        $log = ApiRequest::where('request_id', $rid)->sole();
        $this->assertSame([200, 'GET', '/api/public/v1/me'], [$log->status, $log->method, $log->path]);
        $this->assertSame('insufficient_scope', ApiRequest::where('status', 403)->value('error_code'));
        $this->assertNotNull(ApiKey::sole()->last_used_at);
        $this->actingAs($this->owner)->get(route('developers.requests', ['status' => 'client']))->assertOk()->assertSee('insufficient_scope')->assertDontSee($rid);
        $this->get(route('developers.requests', ['q' => $rid]))->assertOk()->assertSee($rid);
    }

    public function test_products_create_update_list_with_idempotency(): void
    {
        $key = $this->newKey();
        $estId = $this->owner->establishment_id;
        $cat = Category::create(['establishment_id' => $estId, 'name' => 'مشروبات API']);
        $body = ['name' => 'قهوة مختصة', 'name_en' => 'Specialty coffee', 'price' => 18.5, 'sku' => 'API-001', 'category' => $cat->public_id,
            'barcodes' => ['6281000000017', ['barcode' => '6281000000024', 'quantity' => 12]]];

        $this->api($key, 'POST', '/products', $body)->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_required');
        $first = $this->api($key, 'POST', '/products', $body, ['Idempotency-Key' => 'order-1'])->assertCreated()
            ->assertJsonPath('object', 'product')->assertJsonPath('price', '18.50')->assertJsonPath('category', $cat->public_id)
            ->assertJsonPath('barcodes.1', ['barcode' => '6281000000024', 'quantity' => 12]);
        $id = $first->json('id');
        $this->api($key, 'POST', '/products', $body, ['Idempotency-Key' => 'order-1'])->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $id);
        $this->assertSame(1, Product::where('establishment_id', $estId)->where('sku', 'API-001')->count());
        $this->api($key, 'POST', '/products', ['price' => 1] + $body, ['Idempotency-Key' => 'order-1'])->assertStatus(409)->assertJsonPath('error.code', 'idempotency_key_reused');

        $this->api($key, 'POST', '/products', ['name' => 'بلا سعر'], ['Idempotency-Key' => 'order-2'])->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.param', 'price');
        $this->api($key, 'POST', '/products', ['name' => 'مكرر', 'price' => 1, 'barcodes' => ['6281000000017']], ['Idempotency-Key' => 'order-3'])->assertStatus(422)
            ->assertJsonPath('error.param', 'barcodes');

        $this->api($key, 'PATCH', "/products/$id", ['price' => 20, 'active' => false, 'barcodes' => []])->assertOk()
            ->assertJsonPath('price', '20.00')->assertJsonPath('active', false)->assertJsonPath('barcodes', [])->assertJsonPath('name', 'قهوة مختصة');
        $this->api($key, 'PATCH', "/products/$id", ['type' => 'service'])->assertStatus(422)->assertJsonPath('error.param', 'type');
        $this->api($key, 'GET', '/products', ['sku' => 'API-001'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->api($key, 'GET', '/products', ['category' => $cat->public_id, 'active' => 'false'])->assertOk()->assertJsonPath('data.0.price', '20.00');
    }

    public function test_cursor_pagination_and_tenant_isolation(): void
    {
        $key = $this->newKey(['products:read']);
        $estId = $this->owner->establishment_id;
        $total = Product::withTemplates()->where('establishment_id', $estId)->count();
        $this->assertGreaterThan(3, $total);

        $page1 = $this->api($key, 'GET', '/products', ['limit' => 2])->assertOk()->assertJsonPath('object', 'list')->assertJsonPath('has_more', true)->assertJsonCount(2, 'data');
        $page2 = $this->api($key, 'GET', '/products', ['limit' => 2, 'starting_after' => $page1->json('next_cursor')])->assertOk()->assertJsonCount(2, 'data');
        $this->assertEmpty(array_intersect(array_column($page1->json('data'), 'id'), array_column($page2->json('data'), 'id')));
        $this->api($key, 'GET', '/products', ['limit' => 500])->assertStatus(422)->assertJsonPath('error.param', 'limit');
        $this->api($key, 'GET', '/products', ['starting_after' => 'zzzzzzzzzzzzzzzzzzzz'])->assertStatus(400)->assertJsonPath('error.code', 'invalid_cursor');

        // منشأة أخرى: منتجاتها غير موجودة لهذا المفتاح
        $otherEst = \App\Models\Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = Product::create(['establishment_id' => $otherEst->id, 'name' => 'صنف غريب', 'sku' => 'F-1', 'type' => 'stock', 'unit' => 'pcs', 'price' => 5, 'cost' => 0]);
        $this->api($key, 'GET', '/products/'.$foreign->public_id)->assertNotFound();
        $this->api($key, 'GET', '/products', ['sku' => 'F-1'])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_categories_tree_and_delete_rules(): void
    {
        $key = $this->newKey();
        $parent = $this->api($key, 'POST', '/categories', ['name' => 'ألبان API'], ['Idempotency-Key' => 'c1'])->assertCreated()->assertJsonPath('object', 'category')->json('id');
        $child = $this->api($key, 'POST', '/categories', ['name' => 'أجبان API', 'parent' => $parent], ['Idempotency-Key' => 'c2'])->assertCreated()->assertJsonPath('parent', $parent)->json('id');
        $this->api($key, 'POST', '/categories', ['name' => 'ألبان API'], ['Idempotency-Key' => 'c3'])->assertStatus(422)->assertJsonPath('error.param', 'name');
        $this->api($key, 'PATCH', "/categories/$parent", ['parent' => $child])->assertStatus(422)->assertJsonPath('error.param', 'parent');
        $this->api($key, 'DELETE', "/categories/$parent")->assertStatus(409)->assertJsonPath('error.code', 'category_in_use');
        $this->api($key, 'DELETE', "/categories/$child")->assertOk()->assertJsonPath('deleted', true);
        $this->api($key, 'GET', "/categories/$child")->assertNotFound();
        $this->api($key, 'GET', '/categories', ['limit' => 100])->assertOk()->assertJsonFragment(['id' => $parent]);
    }

    public function test_rotate_revoke_ip_rate_limit_and_expiry(): void
    {
        $old = $this->newKey(['products:read']);
        $row = ApiKey::sole();

        // تدوير بمهلة يوم: القديم يعمل حتى انتهائها، والجديد بالنطاقات نفسها
        $this->post(route('developers.keys.rotate', $row), ['grace' => 24])->assertSessionHasNoErrors();
        $new = session('api_key')['value'];
        $this->api($old, 'GET', '/me')->assertOk();
        $this->api($new, 'GET', '/me')->assertOk()->assertJsonPath('key.scopes', ['products:read']);
        $this->assertTrue($row->fresh()->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->travel(25)->hours();
        $this->api($old, 'GET', '/me')->assertStatus(401);
        $this->travelBack();

        // تدوير فوري ثم إلغاء
        $newRow = ApiKey::where('rotated_from_id', $row->id)->sole();
        $this->post(route('developers.keys.rotate', $newRow), ['grace' => 0])->assertSessionHasNoErrors();
        $third = session('api_key')['value'];
        $this->api($new, 'GET', '/me')->assertStatus(401);
        $this->post(route('developers.keys.revoke', ApiKey::where('rotated_from_id', $newRow->id)->sole()))->assertSessionHasNoErrors();
        $this->api($third, 'GET', '/me')->assertStatus(401);

        // عناوين IP المسموحة
        $ipKey = $this->newKey(['products:read'], ['allowed_ips' => "10.0.0.1\n192.168.0.0/16"]);
        $this->api($ipKey, 'GET', '/me')->assertForbidden()->assertJsonPath('error.code', 'ip_not_allowed');
        ApiKey::latest('id')->first()->update(['allowed_ips' => ['127.0.0.0/8']]);
        $this->api($ipKey, 'GET', '/me')->assertOk();

        // الحد بالدقيقة
        $limited = ApiKey::latest('id')->first();
        for ($i = 0; $i < $limited->rate_limit; $i++) {
            RateLimiter::hit('public-api|'.$limited->id, 60);
        }
        $this->api($ipKey, 'GET', '/me')->assertStatus(429)->assertJsonPath('error.type', 'rate_limit_error')->assertHeader('Retry-After')->assertHeader('X-RateLimit-Remaining', '0');
    }
}
