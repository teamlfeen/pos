<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerJoinController;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** النطاق الخاص لكل متجر: الربط والتحقق من DNS، ونقطة ask لـ Caddy، والعزل بين المتاجر، والروابط العامة */
class StoreDomainTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        config(['platform.domain_ip' => '203.0.113.10', 'platform.domain_cname' => 'edge.platform.test', 'platform.reserved_suffix' => 'platform.test']);
        StoreDomain::$resolver = fn (string $d) => match ($d) {
            'pos.mystore.test' => [['type' => 'A', 'ip' => '203.0.113.10']],
            'shop.cname.test' => [['type' => 'CNAME', 'target' => 'edge.platform.test.']],
            'pos.wrong.test' => [['type' => 'A', 'ip' => '198.51.100.7']],
            'edge.platform.test' => [['type' => 'A', 'ip' => '203.0.113.10']],
            default => [],
        };
    }

    protected function tearDown(): void
    {
        StoreDomain::$resolver = null;
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    private function link(Establishment $est, string $domain): Establishment
    {
        $est->forceFill(['custom_domain' => $domain, 'domain_verified_at' => now()])->save();

        return $est;
    }

    private function invoice(): Invoice
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = \App\Models\Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->firstOrFail();
        \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => round((float) $product->price, 2) + 100]],
        ])->assertCreated()->json('id');
        auth()->logout();

        return Invoice::findOrFail($id);
    }

    public function test_dns_check_accepts_a_or_cname_to_the_server_only(): void
    {
        $this->assertTrue(StoreDomain::check('pos.mystore.test')['ok']);
        $this->assertTrue(StoreDomain::check('shop.cname.test')['ok']);

        // CNAME صحيح لكن رابط المنصة لا يصل إلى الخادم (خلف وكيل): لا يُفعَّل، ورسالة واضحة
        $resolver = StoreDomain::$resolver;
        StoreDomain::$resolver = fn (string $d) => $d === 'edge.platform.test' ? [['type' => 'A', 'ip' => '104.21.19.17']] : $resolver($d);
        $r = StoreDomain::check('shop.cname.test');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('السجل صحيح', $r['error']);
        StoreDomain::$resolver = $resolver;

        // بلا POS_DOMAIN_CNAME: الهدف مضيف المنصة نفسه
        config(['platform.domain_cname' => null, 'app.url' => 'https://pos.platform.test']);
        $this->assertSame('pos.platform.test', StoreDomain::targetCname());
        config(['platform.domain_cname' => 'edge.platform.test']);
        $wrong = StoreDomain::check('pos.wrong.test');
        $this->assertFalse($wrong['ok']);
        $this->assertStringContainsString('198.51.100.7', $wrong['error']);
        $this->assertFalse(StoreDomain::check('none.test')['ok']);

        $this->assertSame('pos.mystore.test', StoreDomain::normalize(' HTTPS://Pos.MyStore.test/login '));
        $this->assertNotNull(StoreDomain::invalidReason('pos.platform.test'));
        $this->assertNotNull(StoreDomain::invalidReason('localhost'));
        $this->assertNotNull(StoreDomain::invalidReason('not a domain'));
        $this->assertNull(StoreDomain::invalidReason('pos.mystore.test'));
    }

    public function test_owner_links_verifies_and_removes_the_domain(): void
    {
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee('data-panel="domain"', false)
            ->assertSee('edge.platform.test')->assertDontSee('203.0.113.10'); // التعليمات CNAME إلى رابط المنصة بلا رقم IP

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'https://POS.wrong.test/'])->assertSessionHas('warning');
        $est = $this->owner->establishment->fresh();
        $this->assertSame('pos.wrong.test', $est->custom_domain);
        $this->assertNull($est->domain_verified_at);
        $this->assertNotNull($est->domain_error);

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'pos.mystore.test'])->assertSessionHas('status');
        $est->refresh();
        $this->assertNotNull($est->domain_verified_at);
        $this->assertNull($est->domain_error);
        $this->actingAs($this->owner)->post(route('manage.domain.verify'))->assertSessionHas('status');

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'pos.platform.test'])->assertSessionHasErrors('custom_domain');
        $other = Establishment::create(['name' => 'متجر آخر']);
        $this->link($other, 'shop.cname.test');
        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'shop.cname.test'])->assertSessionHasErrors('custom_domain');

        $this->actingAs($this->owner)->delete(route('manage.domain.destroy'))->assertSessionHas('status');
        $this->assertNull($est->fresh()->custom_domain);
    }

    public function test_only_the_owner_manages_the_domain(): void
    {
        $manager = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->get()->first(fn ($u) => $u->can('settings'));
        $this->assertNotNull($manager);
        $this->actingAs($manager)->put(route('manage.domain'), ['custom_domain' => 'pos.mystore.test'])->assertForbidden();
        $this->assertNull($this->owner->establishment->fresh()->custom_domain);
    }

    public function test_caddy_asks_before_issuing_a_certificate(): void
    {
        $this->getJson('/api/caddy/ask?domain=pos.mystore.test')->assertNotFound();
        $this->owner->establishment->forceFill(['custom_domain' => 'pos.mystore.test'])->save();
        $this->getJson('/api/caddy/ask?domain=pos.mystore.test')->assertNotFound(); // غير مُتحقق بعد
        $this->link($this->owner->establishment, 'pos.mystore.test');
        $this->get('/api/caddy/ask?domain=pos.mystore.test')->assertOk();
        $this->get('/api/caddy/ask?domain=evil.test')->assertNotFound();
    }

    public function test_store_domain_serves_its_store_only(): void
    {
        $this->link($this->owner->establishment, 'pos.mystore.test');
        $invoice = $this->invoice();

        $this->get('http://pos.mystore.test/login')->assertOk();
        $this->get('http://pos.mystore.test/i/'.$invoice->public_token)->assertOk();
        $this->get('http://unknown.test/login')->assertNotFound();
        $this->get('http://pos.mystore.test/admin/login')->assertNotFound();

        // نطاق متجر آخر لا يعرض فاتورة هذا المتجر ولو عُرف رمزها
        $this->link(Establishment::create(['name' => 'متجر آخر']), 'shop.cname.test');
        $this->get('http://shop.cname.test/i/'.$invoice->public_token)->assertNotFound();
        // ونطاق المنصة يبقى يعمل
        $r = $this->get('http://localhost/i/'.$invoice->public_token);
        $r->assertOk();
    }

    public function test_session_of_another_store_is_signed_out_on_a_store_domain(): void
    {
        $this->link($this->owner->establishment, 'pos.mystore.test');
        $this->actingAs($this->owner)->get('http://pos.mystore.test/')->assertOk();

        $other = Establishment::create(['name' => 'متجر آخر']);
        $this->link($other, 'shop.cname.test');
        $this->actingAs($this->owner)->get('http://shop.cname.test/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_public_links_use_the_store_domain_once_verified(): void
    {
        $invoice = $this->invoice();
        $this->actingAs($this->owner);
        $this->assertStringStartsWith(url('/i/'), StoreDomain::route('invoices.public', $invoice->public_token));

        $this->link($this->owner->establishment, 'pos.mystore.test');
        $this->owner->unsetRelation('establishment');
        $this->assertSame('https://pos.mystore.test/i/'.$invoice->public_token, StoreDomain::route('invoices.public', $invoice->public_token));
        $store = OnlineStore::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        if ($store) {
            $this->assertStringStartsWith('https://pos.mystore.test/s/', $store->url());
        }
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('https://pos.mystore.test/i/'.$invoice->public_token, false);

        // الرابط الموقّع لرمز الانضمام يُبنى بالنطاق ويعمل عليه
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $join = CustomerJoinController::url($register);
        $this->assertStringStartsWith('https://pos.mystore.test/join/', $join);
        auth()->logout();
        $this->get($join)->assertOk();
    }
}
