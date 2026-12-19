<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\ShipmentType;
use App\Models\User;
use App\PublicApi\OpenApi;
use App\PublicApi\SandboxEnv;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** بوابة المطورين وبيئة التجربة (TAS-3371، المرحلة 6): الدليل والمرجع وملف OpenAPI، ومنشأة التجربة ومفاتيح lf_test_ */
class PublicApiPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function newKey(array $over = []): string
    {
        $this->actingAs($this->owner)->post(route('developers.keys.store'), $over + ['name' => 'تكامل', 'scopes' => ['products:read', 'shipments:read'], 'rate_limit' => 600])
            ->assertSessionHasNoErrors();

        return session('api_key')['value'];
    }

    private function api(string $key, string $uri)
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$key])->getJson('/api/public/v1'.$uri);
    }

    public function test_every_public_route_is_documented_in_the_openapi_file_and_the_portal(): void
    {
        $ops = OpenApi::operations();
        $this->assertGreaterThan(50, count($ops));
        foreach ($ops as $op) {
            $this->assertNotNull($op['summary'], 'بلا وصف في OpenApi::OPERATIONS: '.$op['name']);
            $this->assertArrayHasKey((string) $op['tag'], OpenApi::TAGS, $op['name']);
            $this->assertTrue($op['name'] === 'me' || $op['scope'] !== null, 'بلا نطاق: '.$op['name']);
        }

        $spec = $this->getJson(route('developer-portal.openapi'))->assertOk()->assertJsonPath('openapi', '3.1.0')->json();
        $this->assertSame('products:read', $spec['paths']['/products']['get']['x-scope']);
        $this->assertContains(['$ref' => '#/components/parameters/IdempotencyKey'], $spec['paths']['/orders']['post']['parameters']);
        $this->assertNotContains(['$ref' => '#/components/parameters/IdempotencyKey'], $spec['paths']['/products/{product}']['patch']['parameters']);
        $this->assertSame('shipment', $spec['paths']['/shipments/{shipment}']['get']['parameters'][0]['name']);
        $this->assertArrayHasKey('201', $spec['paths']['/bookings']['post']['responses']);
        $this->assertArrayHasKey('restaurant:write', $spec['components']['securitySchemes']['oauth']['flows']['authorizationCode']['scopes']);

        // البوابة عامة بلا دخول: الدليل بفهرسه، وكل نقطة في المرجع
        $page = $this->get(route('developer-portal'))->assertOk()->assertSee(__('بوابة المطورين'))->assertSee('Idempotency-Key')
            ->assertSee('id="d1"', false)->assertSee(__('جرّب الطلب'))->assertSee('kitchen_ticket.updated');
        foreach ($ops as $op) {
            $page->assertSee('data-try="'.strtoupper($op['method']).' '.$op['path'].'"', false);
        }
        $this->get(route('developer-portal', ['lang' => 'en']))->assertOk()->assertSee('Developer portal')
            ->assertSee('<article id="guide" class="doc" lang="en" dir="ltr">', false);

        // الدليل الإنجليزي ترجمة للعربي بالعناوين نفسها، فلا يتأخر عنه حين يُضاف قسم
        $headings = fn (string $file) => preg_match_all('/^#{2,3} /m', (string) file_get_contents(base_path($file)));
        $this->assertSame($headings('docs/PUBLIC_API.md'), $headings('docs/PUBLIC_API.en.md'));
    }

    public function test_the_sandbox_is_a_separate_demo_establishment_reached_only_by_test_keys(): void
    {
        // مفتاح التجربة يحتاج البيئة أولًا
        $this->actingAs($this->owner)->post(route('developers.keys.store'), ['name' => 'x', 'scopes' => ['products:read'], 'rate_limit' => 60, 'mode' => 'test'])
            ->assertSessionHasErrors('mode');
        $this->get(route('developers.index'))->assertOk()->assertSee(__('إنشاء بيئة التجربة'));

        $this->post(route('developers.sandbox.store'), ['kind' => 'retail'])->assertSessionHasNoErrors();
        $sandbox = SandboxEnv::of($this->owner->establishment_id);
        $this->assertTrue($sandbox->is_demo);
        $this->assertGreaterThan(0, Product::where('establishment_id', $sandbox->id)->count());
        $this->assertNotSame($this->owner->establishment_id, $sandbox->id);

        $test = $this->newKey(['mode' => 'test']);
        $live = $this->newKey();
        $this->assertStringStartsWith('lf_test_', $test);
        $this->assertStringStartsWith('lf_live_', $live);
        $this->api($test, '/me')->assertOk()->assertJsonPath('id', $sandbox->public_id)->assertJsonPath('key.mode', 'test');
        $this->api($live, '/me')->assertOk()->assertJsonPath('id', $this->owner->establishment->public_id)->assertJsonPath('key.mode', 'live');
        $mine = Product::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
        $this->api($test, '/products/'.$mine->public_id)->assertNotFound();
        $this->api($live, '/products/'.$mine->public_id)->assertOk();

        // صفحة المفاتيح تجمع البيئتين، وسجل الطلبات كذلك
        $this->get(route('developers.index'))->assertOk()->assertSee(__('تجربة'))->assertSee(__('إعادة الضبط'));
        $this->get(route('developers.requests'))->assertOk()->assertSee('/api/public/v1/me');
        $testKey = ApiKey::where('establishment_id', $sandbox->id)->sole();
        $this->post(route('developers.keys.revoke', $testKey))->assertRedirect();
        $this->api($test, '/me')->assertStatus(401);

        // إعادة الضبط بشركة شحن: تُحذف البيئة القديمة بكل بياناتها ومفاتيحها
        $test = $this->newKey(['mode' => 'test']);
        $this->post(route('developers.sandbox.store'), ['kind' => 'courier'])->assertSessionHasNoErrors();
        $this->assertNull(Establishment::find($sandbox->id));
        $this->api($test, '/me')->assertStatus(401);
        $new = SandboxEnv::of($this->owner->establishment_id);
        $this->assertTrue(ShipmentType::where('establishment_id', $new->id)->exists());
        $courier = $this->newKey(['mode' => 'test']);
        $this->api($courier, '/shipment-types')->assertOk()->assertJsonPath('object', 'list');

        $this->delete(route('developers.sandbox.destroy'))->assertRedirect();
        $this->assertNull(SandboxEnv::of($this->owner->establishment_id));
        $this->api($courier, '/me')->assertStatus(401);
        $this->api($live, '/me')->assertOk();
    }
}
