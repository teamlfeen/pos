<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نمط تطبيقات الطلب في المنيو، ودخول العميل بالجوال، وطلباته ونقاطه (TAS-3157) */
class MenuAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الحساب', 'owner_name' => 'سالم', 'email' => 'acct@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'acct@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset($over['template'] ?? 'classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => (int) $d['cover']['on'], 'logo' => 1, 'height' => $d['cover']['height'], 'overlay' => $d['cover']['overlay']],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function token(): string
    {
        return $this->register->branch->fresh()->menu_token;
    }

    private function order(array $data = [])
    {
        return $this->postJson(route('branch.menu.order', $this->token()), $data + ['method' => 'pickup', 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function login(string $phone = '0551234567', string $name = 'ريم'): array
    {
        $base = route('branch.menu.account', $this->token());
        $code = $this->postJson($base.'/code', ['phone' => $phone])->assertOk()->json('debug_code');
        $res = $this->postJson($base.'/verify', ['phone' => $phone, 'code' => $code])->assertOk()->json();

        return ($res['need_name'] ?? false) ? $this->postJson($base.'/name', ['name' => $name])->assertOk()->json() : $res;
    }

    public function test_merchant_picks_the_app_layout_and_its_tabs_and_the_menu_shows_the_top_bar_and_tabs(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('name="layout"', false)->assertSee('نمط تطبيقات الطلب')->assertSee('name="tabs[]"', false);
        $this->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'tabs' => ['home', 'orders', 'account']]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame('app', $d['layout']);
        $this->assertSame(['home', 'orders', 'account'], $d['tabs']);
        $this->put(route('menu-settings.design.save'), $this->form(['layout' => 'tablet']))->assertSessionHasErrors('layout');
        auth()->logout();

        $html = $this->get('/m/'.$this->token())->assertOk()->assertSee('data-menu-app', false)->assertSee('data-app-tabs', false)
            ->assertSee('data-tab="orders"', false)->assertSee('data-tab="account"', false)->assertDontSee('data-tab="points"', false)->assertSee('id="mAcct"', false)->getContent();
        // السلة في الشريط العلوي
        $this->assertMatchesRegularExpression('/id="mCartBtn" data-always/', $html);

        // القالب «تطبيق طلبات» يختار نمط التطبيقات، والتبويبات المختارة تبقى، و«النقاط» تظهر مع برنامج الولاء
        $this->assertSame('app', MenuDesign::preset('app')['layout']);
        $this->assertSame(['home', 'orders', 'account'], MenuDesign::applyTemplate($d, 'app')['tabs']);
        $this->assertSame('page', MenuDesign::applyTemplate($d, 'classic')['layout']);
        $this->assertSame(['home', 'orders'], MenuDesign::clean(['tabs' => ['orders', 'bogus']])['tabs']);
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'tabs' => ['home', 'points']]))->assertSessionHasNoErrors();
        $this->get('/m/'.$this->token())->assertOk()->assertDontSee('data-tab="points"', false); // بلا ولاء لا تبويب نقاط
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner)->put(route('addons.update', 'loyalty'), ['on' => 1]);
        auth()->logout();
        $est = $this->owner->establishment->fresh();
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['loyalty' => ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.1]])])->save();
        $this->assertSame(['home', 'points'], MenuDesign::for($this->register->branch->fresh())['tabs']);
        $this->get('/m/'.$this->token())->assertOk()->assertSee('data-tab="points"', false)->assertSee('id="mAppPts"', false);
    }

    public function test_page_layout_stays_the_default_without_account(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->assertSame('page', MenuDesign::defaults($this->owner->establishment)['layout']);
        $this->get('/m/'.$this->token())->assertOk()->assertDontSee('data-menu-app', false)->assertDontSee('id="mAcct"', false)->assertDontSee('id="mWho"', false);
        $this->getJson(route('branch.menu.account', $this->token()))->assertOk()->assertJson(['mode' => 'guest', 'customer' => null]);
    }

    public function test_merchant_requires_login_and_the_customer_signs_in_with_a_code_and_orders_under_their_account(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'customer' => 'login']);
        $this->assertSame('login', MenuOrdering::customerMode($this->register->branch->fresh()));
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()->assertSee('name="ordering[customer]"', false);
        auth()->logout();
        $this->get('/m/'.$this->token())->assertOk()->assertSee('id="mWho"', false)->assertSee('data-who="login"', false);

        // بلا دخول يُرفض الطلب
        $this->order(['name' => 'زائر', 'phone' => '0559999999'])->assertUnprocessable()->assertJsonValidationErrors('login');

        $me = $this->login();
        $this->assertSame('ريم', $me['customer']['name']);
        $this->assertSame([], $me['orders']);

        // الاسم والجوال من الحساب، ولا يُطلبان في النموذج
        $id = $this->order()->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $party = Party::findOrFail($req->party_id);
        $this->assertSame($this->owner->establishment_id, $party->establishment_id);
        $this->assertSame('ريم', $req->contact['name']);

        // التأكيد ينقل العميل إلى طلب المطعم (فتُحسب نقاطه عند الدفع)
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $this->assertSame($party->id, RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id)->party_id);
        auth()->logout();

        $orders = $this->getJson(route('branch.menu.account', $this->token()))->assertOk()->json('orders');
        $this->assertCount(1, $orders);
        $this->assertSame($this->burger->id, $orders[0]['items'][0]['product_id']);
        $this->assertStringContainsString('/o/'.$req->public_id, $orders[0]['receipt']);
        // صف «طلباتي» نفسه في المنيو (TAS-3401): الحالة وتبويبها
        $this->assertSame(['accepted', 'current', $req->id], [$orders[0]['state'], $orders[0]['group'], $orders[0]['id']]);

        // الخروج يعيده زائرًا
        $this->postJson(route('branch.menu.account.logout', $this->token()))->assertOk()->assertJson(['customer' => null]);
        $this->order(['name' => 'زائر', 'phone' => '0559999999'])->assertUnprocessable();
    }

    public function test_both_mode_takes_guests_and_signed_in_customers_and_shows_points(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'customer' => 'both']);
        $this->order(['name' => 'سريع', 'phone' => '0558888888'])->assertCreated();
        $this->assertNull(TableRequest::latest('id')->first()->party_id);

        $this->actingAs($this->owner)->put(route('addons.update', 'loyalty'), ['on' => 1]);
        auth()->logout();
        $est = $this->owner->establishment->fresh();
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['loyalty' => ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 50]])])->save();
        $me = $this->login('0557777777', 'نورة');
        Party::where('establishment_id', $est->id)->where('phone', $me['customer']['phone'])->update(['loyalty_points' => 120]);
        $points = $this->getJson(route('branch.menu.account', $this->token()))->assertOk()->json('points');
        $this->assertSame(120, $points['balance']);
        $this->assertEquals(12.0, $points['worth']);

        // طلبات عميل آخر لا تظهر له
        $this->order()->assertCreated();
        $this->postJson(route('branch.menu.account.logout', $this->token()))->assertOk();
        $this->login('0556666666', 'هند');
        $this->assertSame([], $this->getJson(route('branch.menu.account', $this->token()))->json('orders'));
    }

    public function test_guest_is_the_default_and_saving_without_the_field_keeps_the_choice(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->assertSame('guest', MenuOrdering::customerMode($this->register->branch->fresh()));
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1], 'customer' => 'always']])->assertSessionHasErrors('ordering.customer');

        // حفظ الإعدادات بلا الحقل يبقي الاختيار السابق
        $this->enable(['pickup' => ['on' => 1], 'customer' => 'both']);
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 25]]);
        $this->assertSame('both', MenuOrdering::customerMode($this->register->branch->fresh(), false));
    }
}
