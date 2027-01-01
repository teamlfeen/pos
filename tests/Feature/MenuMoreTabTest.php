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

/** تبويب «المزيد» بدل «حسابي» في المنيو، وزر اللغة يخرج من الرأس إليه (TAS-3408) */
class MenuMoreTabTest extends TestCase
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
            'store_name' => 'مطعم المزيد', 'owner_name' => 'سالم', 'email' => 'more@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'more@food.test')->first();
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

    private function app(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'tabs' => ['home', 'orders', 'account']]))->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function loyalty(): void
    {
        $this->actingAs($this->owner)->put(route('addons.update', 'loyalty'), ['on' => 1]);
        auth()->logout();
        $est = $this->owner->establishment->fresh();
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['loyalty' => ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.1]])])->save();
    }

    public function test_the_account_tab_is_more_and_the_language_button_leaves_the_header(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'delivery' => ['on' => 1]]);
        $this->app();
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('<span class="store-bnav-label">المزيد</span>', $html);
        $this->assertStringNotContainsString('data-lang-btn="', $html);
        $this->assertStringNotContainsString('>حسابي</span>', $html);
        // أقسام «المزيد» ونصوصها في السكربت، واللغة فيها
        $this->assertStringContainsString('function moreView()', $html);
        foreach (['الحساب', 'المحفظة', 'العناوين المحفوظة', 'اللغة والعرض', 'تواصل معنا', 'اجعله الافتراضي'] as $t) {
            $this->assertStringContainsString('\\u0022'.$t.'\\u0022', $html);
        }
        // الإنجليزية
        $this->withHeader('Accept-Language', 'en')->get('/m/'.$this->token().'?lang=en');
        $en = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('<span class="store-bnav-label">More</span>', $en);
        $this->assertStringContainsString('\\u0022Saved addresses\\u0022', $en);
        $this->assertStringNotContainsString('data-lang-btn="', $en);
    }

    public function test_a_menu_without_customer_accounts_keeps_the_language_button_in_the_header(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('data-lang-btn="', $html);
        $this->assertStringNotContainsString('id="mAcct"', $html);
    }

    public function test_the_header_account_button_also_reaches_more_so_the_language_button_goes(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'customer' => 'both']);
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('data-hdr-acct', $html);
        $this->assertStringNotContainsString('data-lang-btn="', $html);
    }

    public function test_contact_hours_and_links_reach_the_more_page(): void
    {
        $branch = $this->register->branch;
        $this->enable(['pickup' => ['on' => 1]]);
        $branch->refresh()->forceFill(['phone' => '0112345678', 'menu_layout' => ['hours' => ['on' => true, 'periods' => [['from' => '00:00', 'to' => '23:59']], 'days' => [0, 1, 2, 3, 4, 5, 6]]]])->save();
        $this->app();
        $html = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $js = fn ($name) => json_decode(str_replace('\\u0022', '"', preg_match("#(?:const |, ){$name} = JSON\\.parse\\('(.*?)'\\)#", $html, $m) ? $m[1] : 'null'), true);
        $this->assertSame([['key' => 'phone', 'label' => 'الاتصال', 'url' => 'tel:0112345678']], $js('LINKS'));
        $contact = $js('CONTACT');
        $this->assertStringContainsString('00:00', $contact['hours']);
        $this->assertSame('0112345678', $contact['phone']);
        $this->assertArrayNotHasKey('policies', $contact); // لا متجر إلكتروني، فلا سياسات
    }

    public function test_the_wallet_shows_only_what_the_store_enabled_with_the_card_with_loyalty(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'customer' => 'both']);
        $me = $this->login();
        $wallet = $this->getJson(route('branch.menu.account', $this->token()))->assertOk()->json('wallet');
        $this->assertSame(['card_url' => null], $wallet); // لا أرصدة ولا ولاء

        $this->loyalty();
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('phone', $me['customer']['phone'])->first();
        $party->forceFill(['loyalty_points' => 80, 'balance' => -25])->save();
        $res = $this->getJson(route('branch.menu.account', $this->token()))->assertOk()->json();
        $this->assertEquals(25.0, $res['wallet']['credit']);
        $this->assertArrayNotHasKey('balance', $res['wallet']);
        $this->assertStringContainsString('/w/', $res['wallet']['card_url']);
        $this->assertSame(80, $res['points']['balance']);

        // الزائر بلا محفظة
        $this->postJson(route('branch.menu.account.logout', $this->token()))->assertOk();
        $this->assertArrayNotHasKey('wallet', $this->getJson(route('branch.menu.account', $this->token()))->json());
    }

    public function test_saved_addresses_live_in_the_customer_account_and_follow_them_to_another_device(): void
    {
        // BUG-4427: العنوان يُحفظ في حساب العميل لا في المتصفح
        $this->enable(['delivery' => ['on' => 1], 'customer' => 'both']);
        $url = route('branch.menu.account.addresses', $this->token());
        $this->postJson($url, ['addresses' => []])->assertUnauthorized(); // الضيف على جهازه فقط

        $this->login();
        $this->assertSame([], $this->getJson(route('branch.menu.account', $this->token()))->json('addresses'));
        $list = $this->postJson($url, ['addresses' => [
            ['key' => 'home', 'address' => 'حي الملقا، شارع 12', 'landmark' => 'بيت 5', 'lat' => 24.8, 'lng' => 46.6],
            ['key' => 'work', 'address' => 'طريق الملك فهد', 'landmark' => null],
        ]])->assertOk()->json('addresses');
        $this->assertCount(2, $list);
        $this->assertSame(['home', 'حي الملقا، شارع 12', 'بيت 5', 24.8], [$list[0]['key'], $list[0]['address'], $list[0]['landmark'], $list[0]['lat']]);

        // جهاز آخر: خروج ثم دخول بالرقم نفسه
        $this->postJson(route('branch.menu.account.logout', $this->token()))->assertOk();
        $this->assertArrayNotHasKey('addresses', $this->getJson(route('branch.menu.account', $this->token()))->json());
        $this->travel(2)->minutes();
        $me = $this->login();
        $this->assertSame(['حي الملقا، شارع 12', 'طريق الملك فهد'], array_column($me['addresses'], 'address'));

        // تعديل الملاحظة يبقي المعرّف، والحذف يُرسل في removed، والأول افتراضي
        [$home, $work] = $me['addresses'];
        $list = $this->postJson($url, ['addresses' => [['id' => $work['id'], 'key' => 'work', 'address' => $work['address'], 'landmark' => 'الدور 3']], 'removed' => [$home['id']]])->assertOk()->json('addresses');
        $this->assertSame([[$work['id'], 'الدور 3']], array_map(fn ($a) => [$a['id'], $a['landmark']], $list));
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('phone', $me['customer']['phone'])->first();
        $this->assertTrue((bool) \App\Services\StoreAddresses::list($party)->first()->is_default);

        // عنوان عميل آخر لا يُحذف
        $this->postJson($url, ['addresses' => [], 'removed' => ['xxxxxxxx']])->assertOk()->assertJsonCount(1, 'addresses');
    }

    public function test_the_old_default_account_icon_becomes_the_more_icon(): void
    {
        $d = MenuDesign::clean(['tab_icons' => ['account' => 't-user', 'orders' => 't-user']]);
        $this->assertSame('t-menu-2', $d['tab_icons']['account']);
        $this->assertSame('t-user', $d['tab_icons']['orders']);
        $this->assertSame('المزيد', MenuDesign::TABS['account']);
    }
}
