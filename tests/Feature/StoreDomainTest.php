<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerJoinController;
use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\EstablishmentDomain;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        StoreDomain::$sslProbe = null;
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    private function link(Establishment $est, string $domain, string $purpose = 'main'): Establishment
    {
        $est->domains()->updateOrCreate(['purpose' => $purpose], ['domain' => $domain, 'verified_at' => now()]);
        $est->unsetRelation('domains');

        return $est;
    }

    private function mainDomain(): ?EstablishmentDomain
    {
        return $this->owner->establishment->domains()->where('purpose', 'main')->first();
    }

    private function invoice(): Invoice
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->firstOrFail();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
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
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->assertSee('data-domain-purpose="main"', false)
            ->assertSee('edge.platform.test')->assertDontSee('203.0.113.10'); // التعليمات CNAME إلى رابط المنصة بلا رقم IP

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'https://POS.wrong.test/'])->assertSessionHas('warning');
        $d = $this->mainDomain();
        $this->assertSame('pos.wrong.test', $d->domain);
        $this->assertNull($d->verified_at);
        $this->assertNotNull($d->error);

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'pos.mystore.test'])->assertSessionHas('status');
        $d->refresh();
        $this->assertSame('pos.mystore.test', $d->domain);
        $this->assertNotNull($d->verified_at);
        $this->assertNull($d->error);
        $this->actingAs($this->owner)->post(route('manage.domain.verify', $d))->assertSessionHas('status');

        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'pos.platform.test'])->assertSessionHasErrors('custom_domain');
        $other = Establishment::create(['name' => 'متجر آخر']);
        $this->link($other, 'shop.cname.test');
        $this->actingAs($this->owner)->put(route('manage.domain'), ['custom_domain' => 'shop.cname.test'])->assertSessionHasErrors('custom_domain');

        // نطاق منشأة أخرى لا يُتحقق منه ولا يُزال من هنا
        $foreign = $other->domains()->first();
        $this->actingAs($this->owner)->delete(route('manage.domain.destroy', $foreign))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('manage.domain.destroy', $d))->assertSessionHas('status');
        $this->assertNull($this->mainDomain());
        $this->assertNotNull($foreign->fresh());
    }

    public function test_pending_domain_updates_live_and_by_the_scheduler(): void
    {
        $ssl = false;
        StoreDomain::$sslProbe = function () use (&$ssl) { return ['ok' => $ssl, 'error' => $ssl ? null : 'pending']; };
        $d = $this->owner->establishment->domains()->create(['purpose' => 'main', 'domain' => 'pos.mystore.test', 'checked_at' => now()->subDay()]);

        // الصفحة تتابع النطاق غير المكتمل، ونقطة الحالة تعيد فحصه
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->assertSee(route('manage.domain.status', $d), false);
        $this->actingAs($this->owner)->getJson(route('manage.domain.status', $d))->assertOk()->assertJson(['verified' => true, 'ssl' => false, 'pending' => true]);
        $this->assertNotNull($d->fresh()->verified_at);

        // صدرت الشهادة: الفحص الدوري يحدّثها دون زر، ثم لا تُتابع الصفحة شيئًا
        $ssl = true;
        $this->artisan('domains:refresh')->assertSuccessful();
        $this->assertNotNull($d->fresh()->ssl_ok_at);
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->assertDontSee('data-domain-live="', false)->assertSee('مفعّل وآمن');
        $this->actingAs($this->owner)->getJson(route('manage.domain.status', $d))->assertJson(['pending' => false, 'ssl' => true]);

        // نطاق منشأة أخرى لا تُقرأ حالته
        $other = Establishment::create(['name' => 'أخرى']);
        $this->link($other, 'shop.cname.test');
        $this->actingAs($this->owner)->getJson(route('manage.domain.status', $other->domains()->first()))->assertForbidden();
        StoreDomain::$sslProbe = null;
    }

    public function test_only_the_owner_manages_the_domain(): void
    {
        $manager = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->get()->first(fn ($u) => $u->can('settings'));
        $this->assertNotNull($manager);
        $this->actingAs($manager)->put(route('manage.domain'), ['custom_domain' => 'pos.mystore.test'])->assertForbidden();
        $this->assertNull($this->mainDomain());
    }

    public function test_caddy_asks_before_issuing_a_certificate(): void
    {
        $this->getJson('/api/caddy/ask?domain=pos.mystore.test')->assertNotFound();
        $this->owner->establishment->domains()->create(['purpose' => 'main', 'domain' => 'pos.mystore.test']);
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

    public function test_store_and_menu_domains_serve_their_pages_and_build_their_links(): void
    {
        $est = $this->owner->establishment;
        $est->forceFill(['addons' => null])->save(); // null = كل الإضافات (المنشآت القديمة)
        $store = OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);
        // فرع مطعم (القائمة لفروع المطاعم فقط)، وهو أول فرع مطعم فيفتحه جذر نطاق المنيو
        $branch = $est->branches()->where('is_active', true)->whereNotNull('menu_token')->orderBy('id')->firstOrFail();
        Activity::where('establishment_id', $est->id)->where('mode', 'restaurant')->update(['mode' => 'retail']);
        $branch->update(['activity_id' => Activity::create(['establishment_id' => $est->id, 'name' => 'مقهى', 'mode' => 'restaurant'])->id]);
        $invoice = $this->invoice();

        // الربط من صفحة النطاقات: الأغراض الثلاثة، ونطاق لكل غرض
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()
            ->assertSee('data-domain-purpose="store"', false)->assertSee('data-domain-purpose="menu"', false);
        $this->actingAs($this->owner)->put(route('manage.domain'), ['purpose' => 'store', 'custom_domain' => 'pos.mystore.test'])->assertSessionHas('status');
        $this->actingAs($this->owner)->put(route('manage.domain'), ['purpose' => 'menu', 'custom_domain' => 'shop.cname.test'])->assertSessionHas('status');
        $this->actingAs($this->owner)->put(route('manage.domain'), ['purpose' => 'main', 'custom_domain' => 'pos.mystore.test'])->assertSessionHasErrors('custom_domain'); // مستعمل لغرض آخر
        $this->actingAs($this->owner)->put(route('manage.domain'), ['purpose' => 'kitchen', 'custom_domain' => 'x.mystore.test'])->assertSessionHasErrors('purpose');
        $this->assertSame(['menu' => 'shop.cname.test', 'store' => 'pos.mystore.test'], $est->domains()->orderBy('purpose')->pluck('domain', 'purpose')->all());
        auth()->logout();

        // نطاق المتجر: جذره يفتح المتجر، وصفحاته تعمل، والدخول والفواتير لا
        $this->get('http://pos.mystore.test/')->assertRedirect('/s/'.$store->slug);
        $home = $this->get('http://pos.mystore.test/s/'.$store->slug)->assertOk();
        // صفحات المتجر الاحترافي على نطاقه، وروابط المنتجات بالنطاق نفسه
        foreach (['products', 'cart', 'login?sso=0'] as $page) {
            $this->get('http://pos.mystore.test/s/'.$store->slug.'/'.$page)->assertOk();
        }
        // الدخول على النطاق الخاص يسأل نطاق المنصة عن جلسة الحساب الموحّد أولًا (TAS-2926)
        $this->get('http://pos.mystore.test/s/'.$store->slug.'/login')->assertRedirect(\App\Services\CustomerAccounts::platformUrl('customer.sso', ['s' => $store->slug]));
        if ($tile = $home->viewData('tiles')->first()) {
            $this->assertStringStartsWith('http://pos.mystore.test/s/'.$store->slug.'/p/', $tile['url']);
            $this->get($tile['url'])->assertOk();
        }
        $this->get('http://pos.mystore.test/media/products/1-abcdefghij.webp')->assertNotFound(); // مسار مسموح (لا صورة بهذا الاسم)
        $this->get('http://pos.mystore.test/terms')->assertOk();
        $this->get('http://pos.mystore.test/login')->assertNotFound();
        $this->get('http://pos.mystore.test/i/'.$invoice->public_token)->assertNotFound();
        $this->get('http://pos.mystore.test/m/'.$branch->menu_token)->assertNotFound();

        // نطاق المنيو: جذره يفتح قائمة أول فرع
        $this->get('http://shop.cname.test/')->assertRedirect('/m/'.$branch->menu_token);
        $this->get('http://shop.cname.test/m/'.$branch->menu_token)->assertOk();
        $this->get('http://shop.cname.test/'.$branch->menu_token)->assertOk(); // الرابط المختصر (TAS-3044)
        $this->get('http://shop.cname.test/s/'.$store->slug)->assertNotFound();

        // الروابط: كل غرض بنطاقه، والفاتورة بنطاق المنصة لأنه لا نطاق أساسيًا
        StoreDomain::setCurrent(null); // كأنها طلب من لوحة التحكم على نطاق المنصة
        $this->actingAs($this->owner);
        $est->unsetRelation('domains');
        $this->owner->unsetRelation('establishment');
        $this->assertSame('https://pos.mystore.test/s/'.$store->slug, $store->fresh()->url());
        $this->assertSame('https://shop.cname.test/'.$branch->menu_token, $branch->fresh()->menuUrl());
        $this->assertStringStartsWith(url('/i/'), StoreDomain::route('invoices.public', $invoice->public_token));
        // ومن داخل نطاق المتجر نفسه: رابط الفاتورة يخرج إلى نطاق المنصة
        StoreDomain::setCurrent($est->fresh(), 'store');
        $this->assertSame(rtrim(config('app.url'), '/').'/i/'.$invoice->public_token, StoreDomain::route('invoices.public', $invoice->public_token));
        StoreDomain::setCurrent(null);

        // بنطاق أساسي: الفاتورة به، والمتجر بنطاقه الخاص
        $this->link($est, 'pos.wrong.test');
        $this->owner->unsetRelation('establishment');
        $this->assertSame('https://pos.wrong.test/i/'.$invoice->public_token, StoreDomain::route('invoices.public', $invoice->public_token));
        $this->assertSame('https://pos.mystore.test/s/'.$store->slug, $store->fresh()->url());

        // إيقاف إضافة المتجر يغلق نطاقه ويخفي غرضه
        auth()->logout();
        $est->forceFill(['addons' => ['restaurant']])->save();
        $this->get('http://pos.mystore.test/s/'.$store->slug)->assertNotFound();
        $this->get('http://shop.cname.test/m/'.$branch->menu_token)->assertOk();
        // يبقى ظاهرًا لإزالته، وبعد الإزالة يختفي غرضه
        $this->owner->unsetRelation('establishment');
        $structure = 'http://localhost'.route('domains.index', [], false);
        $this->actingAs($this->owner)->get($structure)->assertOk()->assertSee('data-domain-purpose="store"', false);
        $this->actingAs($this->owner)->delete('http://localhost'.route('manage.domain.destroy', $est->domains()->where('purpose', 'store')->first(), false))->assertSessionHas('status');
        $this->owner->unsetRelation('establishment');
        $this->actingAs($this->owner)->get($structure)->assertOk()->assertDontSee('data-domain-purpose="store"', false)->assertSee('data-domain-purpose="menu"', false);
    }

    public function test_domains_live_in_their_own_table(): void
    {
        $this->assertFalse(Schema::hasColumn('establishments', 'custom_domain'));
        $this->assertTrue(Schema::hasTable('establishment_domains'));
    }
}
