<?php

namespace Tests\Feature;

use App\Models\DomainVerification;
use App\Models\EstablishmentDomain;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\DomainOwnership;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** إثبات ملكية نطاق المتجر للمنصات الخارجية: وسم meta، وملف الجذر، وسجل TXT (TAS-3281) */
class DomainOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment;
        $this->store = OnlineStore::where('establishment_id', $est->id)->orderBy('id')->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        StoreDomain::setCurrent(null);
        DomainOwnership::$txtResolver = null;
        parent::tearDown();
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');
    }

    private function domain(string $purpose, string $domain, bool $verified = true): EstablishmentDomain
    {
        return EstablishmentDomain::create(['establishment_id' => $this->owner->establishment_id, 'purpose' => $purpose, 'domain' => $domain, 'verified_at' => $verified ? now() : null]);
    }

    private function add(array $data)
    {
        return $this->actingAs($this->owner)->post(route('domain-ownership.store'), $data);
    }

    public function test_page_lists_domains_and_empty_state(): void
    {
        $this->domain('store', 'shop.owner-test.com');
        $this->actingAs($this->owner)->get(route('domain-ownership.index'))->assertOk()
            ->assertSee('data-ownership-empty', false)->assertSee('shop.owner-test.com')->assertSee($this->store->slug)->assertSee('dlg-verify', false);
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->assertSee(route('domain-ownership.index'));
    }

    public function test_meta_tag_is_injected_on_store_menu_login_and_custom_root(): void
    {
        $this->domain('store', 'shop.owner-test.com');
        $this->domain('main', 'pos.owner-test.com');
        $this->add(['platform' => 'meta', 'method' => 'meta', 'meta_tag' => '<meta name="facebook-domain-verification" content="abc123xyz" />'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $v = DomainVerification::firstOrFail();
        $this->assertSame(['facebook-domain-verification', 'abc123xyz'], [$v->name, $v->content]);
        $this->assertSame('created', $v->history[0]['action']);

        $tag = '<meta name="facebook-domain-verification" content="abc123xyz">';
        $this->guest();
        $this->get(route('store.show', $this->store->slug))->assertOk()->assertSee($tag, false);
        // جذر نطاق المتجر الخاص يعرض الوسم ثم ينقل الزائر إلى المتجر
        $this->get('http://shop.owner-test.com/')->assertOk()->assertSee($tag, false)->assertSee('http-equiv="refresh"', false)->assertSee('/s/'.$this->store->slug, false);
        // جذر النطاق الأساسي الخاص وصفحة الدخول عليه
        $this->get('http://pos.owner-test.com/')->assertOk()->assertSee($tag, false)->assertSee('/login', false);
        $this->get('http://pos.owner-test.com/login')->assertOk()->assertSee($tag, false);
        // صفحة الدخول على نطاق المنصة لا تحمل وسوم أي منشأة
        $this->get('http://localhost/login')->assertOk()->assertDontSee('abc123xyz');
    }

    public function test_custom_root_still_redirects_without_meta_tags(): void
    {
        $this->domain('store', 'shop.owner-test.com');
        $this->domain('main', 'pos.owner-test.com');
        $this->get('http://shop.owner-test.com/')->assertRedirect();
        $this->get('http://pos.owner-test.com/')->assertRedirect();
    }

    public function test_value_only_uses_platform_tag_name_and_unsafe_tags_are_rejected(): void
    {
        $this->add(['platform' => 'google', 'method' => 'meta', 'meta_tag' => 'G-abc_123-xyz'])->assertSessionHasNoErrors();
        $this->assertSame('google-site-verification', DomainVerification::firstOrFail()->name);

        foreach ([
            '<meta name="x" content="y"><script>alert(1)</script>',
            '<script>alert(1)</script>',
            '<meta http-equiv="refresh" content="0;url=https://evil.test">',
            '<meta name="x" content="y" onload="alert(1)">',
            '<meta name="x" content="a&quot;><script>">',
            'abc"><script>alert(1)</script>',
        ] as $bad) {
            $this->add(['platform' => 'other', 'label' => 'منصة', 'method' => 'meta', 'meta_tag' => $bad, 'meta_name' => 'x'])->assertSessionHasErrors('meta_tag');
        }
        // بلا اسم وسم للمنصة «أخرى» يُطلب الاسم
        $this->add(['platform' => 'other', 'label' => 'منصة', 'method' => 'meta', 'meta_tag' => 'abc'])->assertSessionHasErrors('meta_tag');
        $this->assertSame(1, DomainVerification::count());
    }

    public function test_root_file_is_served_on_custom_domains_and_store_link_only(): void
    {
        $this->domain('store', 'shop.owner-test.com');
        $this->domain('main', 'pos.owner-test.com');
        $this->domain('menu', 'pending.owner-test.com', false);
        $file = UploadedFile::fake()->createWithContent('google1234abcd.html', 'google-site-verification: google1234abcd.html');
        $this->add(['platform' => 'google', 'method' => 'file', 'file_upload' => $file])->assertSessionHasNoErrors();
        $this->add(['platform' => 'bing', 'method' => 'file', 'file_name' => 'BingSiteAuth.xml', 'file_content' => '<?xml version="1.0"?><users><user>ABC123</user></users>'])->assertSessionHasNoErrors();

        $this->guest();
        $this->get('http://shop.owner-test.com/google1234abcd.html')->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")->assertSeeText('google-site-verification: google1234abcd.html');
        $this->get('http://pos.owner-test.com/BingSiteAuth.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get('/s/'.$this->store->slug.'/google1234abcd.html')->assertOk()->assertSeeText('google1234abcd');
        // نطاق المنصة نفسه، والنطاق غير المفعّل، والملف غير الموجود
        $this->get('http://localhost/google1234abcd.html')->assertNotFound();
        $this->get('http://pending.owner-test.com/google1234abcd.html')->assertNotFound();
        $this->get('http://shop.owner-test.com/other1234.html')->assertNotFound();
        // ملف منشأة لا يُخدم على نطاق منشأة أخرى
        $other = User::where('email', 'trial@sabeel.test')->firstOrFail();
        EstablishmentDomain::create(['establishment_id' => $other->establishment_id, 'purpose' => 'main', 'domain' => 'pos.other-test.com', 'verified_at' => now()]);
        $this->get('http://pos.other-test.com/google1234abcd.html')->assertNotFound();
    }

    public function test_unsafe_file_names_and_contents_are_rejected(): void
    {
        foreach (['robots.txt', '../x.txt', 'shell.php', 'a b.html', '.htaccess', 'index.html', 'favicon.ico'] as $name) {
            $this->add(['platform' => 'other', 'label' => 'منصة', 'method' => 'file', 'file_name' => $name, 'file_content' => 'abc'])->assertSessionHasErrors('file_name');
        }
        $this->add(['platform' => 'google', 'method' => 'file', 'file_name' => 'google1.html', 'file_content' => '<html><script>alert(1)</script></html>'])->assertSessionHasErrors('file_content');
        $this->add(['platform' => 'google', 'method' => 'file', 'file_name' => 'google1.html', 'file_content' => '<a href="#" onclick="x()">x</a>'])->assertSessionHasErrors('file_content');
        $this->add(['platform' => 'google', 'method' => 'file', 'file_upload' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')])->assertSessionHasErrors('file_upload');
        $this->add(['platform' => 'google', 'method' => 'file'])->assertSessionHasErrors('file_upload');
        // اسم مكرر
        $this->add(['platform' => 'google', 'method' => 'file', 'file_name' => 'google1.html', 'file_content' => 'google-site-verification: google1.html'])->assertSessionHasNoErrors();
        $this->add(['platform' => 'google', 'method' => 'file', 'file_name' => 'google1.html', 'file_content' => 'other'])->assertSessionHasErrors('file_name');
        $this->assertSame(1, DomainVerification::count());
    }

    public function test_txt_record_only_for_own_domain_and_is_checked_in_dns(): void
    {
        $this->add(['platform' => 'meta', 'method' => 'dns', 'txt_host' => 'lfeen.com', 'txt_value' => 'facebook-domain-verification=abc'])->assertSessionHasErrors('method');
        $this->actingAs($this->owner)->get(route('domain-ownership.index'))->assertOk()->assertSee('data-no-txt', false);

        $this->domain('store', 'shop.owner-test.com.sa', false);
        $this->assertSame(['shop.owner-test.com.sa', 'owner-test.com.sa'], DomainOwnership::txtHosts($this->owner->establishment));
        $this->add(['platform' => 'meta', 'method' => 'dns', 'txt_host' => 'evil.test', 'txt_value' => 'x'])->assertSessionHasErrors('txt_host');
        $this->add(['platform' => 'meta', 'method' => 'dns', 'txt_host' => 'owner-test.com.sa', 'txt_value' => '"facebook-domain-verification=abc"'])->assertSessionHasNoErrors();
        $v = DomainVerification::firstOrFail();
        $this->assertSame('facebook-domain-verification=abc', $v->content);
        $this->actingAs($this->owner)->get(route('domain-ownership.index'))->assertOk()->assertSee('facebook-domain-verification=abc')->assertSee('<code>@</code>', false);

        DomainOwnership::$txtResolver = fn ($host) => [['type' => 'TXT', 'txt' => 'v=spf1 -all']];
        $this->actingAs($this->owner)->post(route('domain-ownership.check', $v))->assertSessionHas('warning');
        $this->assertFalse($v->fresh()->check_ok);
        // الملاحظة تُحفظ بمفتاحها فتُعرض بلغة من يفتح الصفحة
        $this->actingAs($this->owner)->withSession(['locale' => 'en'])->get(route('domain-ownership.index'))->assertOk()
            ->assertSee('We found other TXT records on owner-test.com.sa, but none has the required value.');

        DomainOwnership::$txtResolver = fn ($host) => $host === 'owner-test.com.sa' ? [['type' => 'TXT', 'txt' => 'v=spf1 -all'], ['type' => 'TXT', 'entries' => ['facebook-domain-verification=abc']]] : [];
        $this->actingAs($this->owner)->post(route('domain-ownership.check', $v))->assertSessionHas('status');
        $v->refresh();
        $this->assertTrue($v->check_ok);
        $this->assertSame('checked', $v->history[0]['action']);
    }

    public function test_live_check_finds_meta_tag_and_file(): void
    {
        $this->domain('store', 'shop.owner-test.com');
        $this->add(['platform' => 'meta', 'method' => 'meta', 'meta_tag' => '<meta content="abc123" name="facebook-domain-verification">'])->assertSessionHasNoErrors();
        $this->add(['platform' => 'google', 'method' => 'file', 'file_name' => 'google9.html', 'file_content' => 'google-site-verification: google9.html'])->assertSessionHasNoErrors();
        [$meta, $file] = DomainVerification::orderBy('id')->get()->all();

        Http::fake([
            'shop.owner-test.com/google9.html' => Http::response("google-site-verification: google9.html\n"),
            'shop.owner-test.com/' => Http::response('<html><head><meta name="facebook-domain-verification" content="abc123"></head></html>'),
            '*' => Http::response('not found', 404),
        ]);
        $this->actingAs($this->owner)->post(route('domain-ownership.check', $meta))->assertSessionHas('status');
        $this->actingAs($this->owner)->post(route('domain-ownership.check', $file))->assertSessionHas('status');
        $this->assertTrue($meta->fresh()->check_ok);
        $this->assertTrue($file->fresh()->check_ok);
        $result = collect($file->fresh()->check_result);
        $this->assertTrue($result->firstWhere('target', 'https://shop.owner-test.com/google9.html')['ok']);
        $this->assertFalse($result->first(fn ($r) => str_contains($r['target'], $this->store->slug))['ok']);
        $this->actingAs($this->owner)->get(route('domain-ownership.index'))->assertOk()->assertSee(__('ظاهر'));
    }

    public function test_edit_resets_check_and_delete_removes_tag(): void
    {
        $this->add(['platform' => 'meta', 'method' => 'meta', 'meta_tag' => 'abc123'])->assertSessionHasNoErrors();
        $v = DomainVerification::firstOrFail();
        $v->forceFill(['check_ok' => true, 'checked_at' => now()])->save();

        $this->actingAs($this->owner)->put(route('domain-ownership.update', $v), ['platform' => 'meta', 'method' => 'meta', 'meta_tag' => 'xyz789'])->assertSessionHasNoErrors();
        $v->refresh();
        $this->assertSame('xyz789', $v->content);
        $this->assertNull($v->check_ok);
        $this->assertSame(['updated', 'created'], array_column($v->history, 'action'));

        $this->actingAs($this->owner)->delete(route('domain-ownership.destroy', $v))->assertRedirect(route('domain-ownership.index'));
        $this->guest();
        $this->get(route('store.show', $this->store->slug))->assertOk()->assertDontSee('xyz789');
    }

    public function test_permissions_and_other_establishments(): void
    {
        $this->add(['platform' => 'meta', 'method' => 'meta', 'meta_tag' => 'abc123']);
        $v = DomainVerification::firstOrFail();

        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->assertFalse($cashier->can('settings'));
        $this->actingAs($cashier)->get(route('domain-ownership.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('domain-ownership.store'), ['platform' => 'meta', 'method' => 'meta', 'meta_tag' => 'x'])->assertForbidden();

        $other = User::where('email', 'trial@sabeel.test')->firstOrFail();
        $this->actingAs($other)->put(route('domain-ownership.update', $v), ['platform' => 'meta', 'method' => 'meta', 'meta_tag' => 'hacked'])->assertNotFound();
        $this->actingAs($other)->delete(route('domain-ownership.destroy', $v))->assertNotFound();
        $this->actingAs($other)->post(route('domain-ownership.check', $v))->assertNotFound();
        $this->assertSame('abc123', $v->fresh()->content);
    }
}
