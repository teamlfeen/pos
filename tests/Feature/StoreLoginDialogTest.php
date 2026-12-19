<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** نافذة دخول العميل المنبثقة في كل صفحات المتجر (TAS-2782)، وصفحة /login تبقى للروابط المباشرة */
class StoreLoginDialogTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'dlg-shop', 'name' => 'متجر النافذة', 'is_active' => true, 'pickup' => true, 'require_login' => true]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function login(): void
    {
        $code = $this->postJson($this->url('login.code'), ['phone' => '0551234567'])->assertOk()->json('debug_code');
        if ($this->postJson($this->url('login.verify'), ['phone' => '0551234567', 'code' => $code])->assertOk()->json('need_name')) {
            $this->postJson($this->url('login.name'), ['name' => 'ريم', 'email' => 'reem@example.com'])->assertOk();
        }
    }

    public function test_every_store_page_carries_the_login_dialog_and_the_links_open_it(): void
    {
        foreach (['show' => null, 'products' => null, 'cart' => null, 'favorites' => null, 'policies' => null] as $page => $_) {
            $html = $this->get($page === 'show' ? route('store.show', $this->store->slug, false) : $this->url($page))->assertOk()->getContent();
            $this->assertStringContainsString('<dialog id="loginDlg"', $html, $page);
            $this->assertSame(1, substr_count($html, 'id="stepPhone"'), $page);
            $this->assertStringContainsString('window.StoreLogin', $html, $page);
        }

        $home = $this->get(route('store.show', $this->store->slug, false));
        // زر «دخول» في الرأس يبقى رابطًا لصفحة الدخول (بلا سكربت) ويفتح النافذة في مكانه
        $home->assertSee('href="'.route('store.login', $this->store->slug).'" class="icon-btn gap-1.5" data-account data-login ', false)
            // «طلباتي» في القائمة والتذييل تفتح النافذة ثم تذهب إلى طلباتي
            ->assertSee('data-login="'.route('store.orders', $this->store->slug).'"', false);

        // السلة في متجر يشترط الدخول: «متابعة الشراء» تفتح النافذة بنص الإتمام
        $this->get($this->url('cart'))->assertSee('data-login="'.route('store.checkout', $this->store->slug).'" data-login-checkout', false);
        $this->store->update(['require_login' => false]);
        $this->get($this->url('cart'))->assertDontSee('data-login-checkout', false);
    }

    public function test_any_link_to_the_login_page_or_pages_that_need_it_opens_the_dialog(): void
    {
        // روابط بلا data-login (الشريط العلوي والقوائم التي يضيفها التاجر) تُعترض أيضًا: صفحة الدخول وطلباتي ومشترياتي الرقمية
        $html = $this->get(route('store.show', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringContainsString('const loginPath = path(', $html);
        $this->assertMatchesRegularExpression('#const guarded = .*'.$this->store->slug.'.{1,8}orders.*'.$this->store->slug.'.{1,8}digital#', $html);
    }

    public function test_the_login_page_stays_for_direct_links_without_a_second_dialog(): void
    {
        $html = $this->get($this->url('login', ['next' => 'checkout']))->assertOk()
            ->assertSee('سجّل الدخول برقم جوالك لإتمام طلبك ومتابعته من «طلباتي».')->getContent();
        $this->assertStringNotContainsString('id="loginDlg"', $html);
        $this->assertSame(1, substr_count($html, 'id="stepPhone"'));
        // الوجهة بعد الدخول
        $this->assertStringContainsString('let next = '.\Illuminate\Support\Js::from(route('store.checkout', $this->store->slug)), $html);
    }

    public function test_signed_in_customers_get_no_dialog_and_login_links_go_to_their_destination(): void
    {
        $this->login();

        $this->get(route('store.show', $this->store->slug, false))->assertOk()->assertDontSee('id="loginDlg"', false)->assertDontSee('data-login', false)->assertSee('ريم');
        $this->get($this->url('cart'))->assertDontSee('data-login', false);
        $this->get($this->url('login', ['next' => 'favorites']))->assertRedirect(route('store.favorites', $this->store->slug));
        $this->get($this->url('login', ['next' => 'https://evil.test']))->assertRedirect($this->store->url());
    }

    public function test_no_dialog_when_phone_login_is_unavailable(): void
    {
        config(['services.sms.driver' => 'log']);
        $this->app['env'] = 'production';

        $html = $this->get(route('store.show', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="loginDlg"', $html);
    }
}
