<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\MerchantController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تطبيق «لفين — التاجر» (TAS-3384): أرقام اللوحة تطابق الويب، والمبيعات والمخزون والقائمة وفتح صفحات الويب داخل التطبيق */
class MerchantApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
        // بيعتان اليوم من صندوق مفتوح
        $register = CashRegister::whereHas('openSession')->first();
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        foreach (Product::where('type', 'stock')->whereNull('parent_id')->orderBy('id')->take(2)->get() as $p) {
            app(SaleService::class)->create($register, ['items' => [['product_id' => $p->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 100000]]], $cashier);
        }
    }

    private function auth(string $email = 'admin@sabeel.test', string $password = 'Admin@123'): array
    {
        $token = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'iPhone 16'])->assertOk()->json('token');

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_endpoints_need_a_token(): void
    {
        foreach (['home', 'dashboard', 'sales', 'stock', 'menu'] as $p) {
            $this->getJson('/api/v1/merchant/'.$p)->assertUnauthorized();
        }
        $this->postJson('/api/v1/merchant/web-session', ['url' => '/products'])->assertUnauthorized();
    }

    public function test_home_lists_branches_periods_and_tabs(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $home = $this->getJson('/api/v1/merchant/home', $this->auth())->assertOk()
            ->assertJsonStructure(['establishment' => ['name', 'logo_url'], 'user' => ['name', 'owner'], 'branches', 'periods', 'tabs', 'unread_notifications']);
        $this->assertCount($owner->branchIds()->count(), $home->json('branches'));
        $this->assertSame(['today', 'yesterday', 'week', '7d', '30d', 'month'], array_column($home->json('periods'), 'key'));
        $this->assertTrue($home->json('tabs.dashboard') && $home->json('tabs.sales') && $home->json('tabs.stock'));
    }

    public function test_dashboard_matches_the_web_dashboard_for_the_same_branch_and_period(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $auth = $this->auth();
        $branch = Branch::whereIn('id', $owner->branchIds())->first();
        foreach ([['range' => '30d'], ['range' => 'month', 'branch_id' => $branch->id], ['range' => 'today']] as $q) {
            $web = $this->actingAs($owner)->get('/?'.http_build_query($q))->assertOk();
            $api = $this->getJson('/api/v1/merchant/dashboard?'.http_build_query($q), $auth)->assertOk();
            foreach (['net', 'count', 'avg', 'returns', 'gross', 'expenses', 'net_profit'] as $k) {
                $this->assertEqualsWithDelta($web->viewData('current')[$k], $api->json('current.'.$k), 0.01, "current.$k ".json_encode($q));
                $this->assertEqualsWithDelta($web->viewData('previous')[$k], $api->json('previous.'.$k), 0.01, "previous.$k ".json_encode($q));
            }
            $this->assertSame($web->viewData('prevRange'), array_values($api->json('previous_range')));
            $this->assertEqualsWithDelta($web->viewData('stock')['cost'], $api->json('stock.cost'), 0.01);
        }
        // البيانات التجريبية فيها مبيعات في آخر 30 يومًا
        $this->assertGreaterThan(0, $this->getJson('/api/v1/merchant/dashboard?range=today', $auth)->json('current.count'));
    }

    public function test_dashboard_rejects_a_branch_outside_the_users_branches(): void
    {
        $this->getJson('/api/v1/merchant/dashboard?branch_id=999999', $this->auth())->assertForbidden();
        $this->getJson('/api/v1/merchant/dashboard?range=forever', $this->auth())->assertUnprocessable();
    }

    public function test_sales_list_invoices_of_the_period_with_the_same_summary(): void
    {
        $auth = $this->auth();
        $sales = $this->getJson('/api/v1/merchant/sales?range=30d', $auth)->assertOk();
        $dash = $this->getJson('/api/v1/merchant/dashboard?range=30d', $auth)->json('current');
        $this->assertEqualsWithDelta($dash['net'], $sales->json('summary.net'), 0.01);
        $this->assertSame($dash['count'] + DB::table('invoices')->where('kind', 'credit_note')->where('status', 'issued')->where('issued_at', '>=', now()->subDays(29)->startOfDay())->count(), $sales->json('meta.total'));
        $first = $sales->json('data.0');
        $this->assertNotNull($first['number']);
        $this->assertStringContainsString('/invoices/', $first['url']);
        $this->assertSame([], $this->getJson('/api/v1/merchant/sales?range=30d&q=zzz-none', $auth)->json('data'));
    }

    public function test_stock_lists_items_with_low_and_out_filters(): void
    {
        $auth = $this->auth();
        $p = DB::table('products')->where('type', 'stock')->whereNull('deleted_at')->orderBy('id')->first();
        DB::table('stock_levels')->where('product_id', $p->id)->update(['quantity' => 0]);
        $all = $this->getJson('/api/v1/merchant/stock', $auth)->assertOk();
        $this->assertGreaterThan(0, $all->json('summary.items'));
        $out = $this->getJson('/api/v1/merchant/stock?filter=out', $auth)->assertOk();
        $this->assertContains($p->name, array_column($out->json('data'), 'name'));
        $this->assertSame('out', collect($out->json('data'))->firstWhere('name', $p->name)['status']);
        $this->assertSame($out->json('meta.total'), $all->json('summary.out'));
    }

    public function test_cashier_without_reports_does_not_see_what_the_web_hides(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $auth = $this->auth('cashier@sabeel.test', 'Cashier@123');
        $home = $this->getJson('/api/v1/merchant/home', $auth)->assertOk();
        $this->assertSame($cashier->canRoute('products'), $home->json('tabs.stock'));
        // الكاشير بلا تقارير يبدأ بالبيع، ولا يرى أرقام اللوحة
        $this->assertSame($cashier->can('reports'), $home->json('tabs.dashboard'));
        $this->assertTrue($home->json('tabs.sell'));
        if (! $cashier->can('reports')) {
            $this->getJson('/api/v1/merchant/dashboard', $auth)->assertForbidden();
        }
        if (! $cashier->canRoute('products')) {
            $this->getJson('/api/v1/merchant/stock', $auth)->assertForbidden();
        }
        $this->assertSame([], $this->getJson('/api/v1/merchant/menu', $auth)->json('settings'));
    }

    public function test_menu_has_the_web_sections_and_settings(): void
    {
        $menu = $this->getJson('/api/v1/merchant/menu', $this->auth())->assertOk();
        $urls = collect($menu->json('main'))->pluck('items')->flatten(1)->pluck('url')->filter();
        $this->assertContains(route('products'), $urls);
        $this->assertContains(route('invoices.index'), $urls);
        $this->assertContains(route('branches.index'), collect($menu->json('settings'))->pluck('items')->flatten(1)->pluck('url')->filter());
    }

    public function test_web_session_opens_a_page_once_without_the_sidebar(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $url = $this->postJson('/api/v1/merchant/web-session', ['url' => route('products')], $this->auth())->assertOk()->json('url');
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/products');
        $this->assertAuthenticatedAs($owner);
        $this->get('/products')->assertOk()->assertSee('in-frame in-app', false);
        $this->assertDatabaseHas('login_events', ['user_id' => $owner->id, 'event' => 'login', 'channel' => 'app']);

        // لمرة واحدة
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertStatus(410);
        $this->assertGuest();
    }

    public function test_web_session_refuses_external_links(): void
    {
        $auth = $this->auth();
        foreach (['https://evil.example/x', '//evil.example', 'https://user@'.parse_url(url('/'), PHP_URL_HOST).'/'] as $bad) {
            $this->postJson('/api/v1/merchant/web-session', ['url' => $bad], $auth)->assertStatus(422);
        }
        $this->assertSame('/invoices?range=7d', MerchantController::localPath('/invoices?range=7d'));
        $this->assertSame('/', MerchantController::localPath(url('/')));
    }
}
