<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\InvoiceRequest;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
    }

    private function login(string $email = 'employee@sabeel.test', string $password = 'Employee@123'): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'iPhone 15'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'permissions', 'establishment', 'branches']])->json('token');
    }

    public function test_login_rejects_wrong_password_and_protects_endpoints(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'wrong', 'device_name' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->getJson('/api/v1/products')->assertUnauthorized();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_employee_browses_catalog_with_units_and_branch_price_then_requests_an_invoice_that_the_cashier_collects(): void
    {
        $token = $this->login();
        $auth = ['Authorization' => 'Bearer '.$token];
        $me = $this->getJson('/api/v1/me', $auth)->assertOk()->json('user');
        $this->assertContains('request-invoice', $me['permissions']);

        $registers = $this->getJson('/api/v1/registers', $auth)->assertOk()->json('data');
        $register = CashRegister::whereHas('openSession')->whereIn('id', array_column($registers, 'id'))->first();
        $this->assertNotNull($register);

        // الكيبل له علبة وكرتون، والباركود يرجّع الوحدة
        $cable = Product::where('name', 'كيبل USB-C')->first();
        $found = collect($this->getJson('/api/v1/products?q='.urlencode('كيبل').'&register_id='.$register->id, $auth)->assertOk()->json('data'))->firstWhere('id', $cable->id);
        $this->assertCount(2, $found['units']);
        $this->assertSame(100.0, (float) $found['stock']);
        $scan = $this->getJson('/api/v1/products/barcode/6281111000010?register_id='.$register->id, $auth)->assertOk();
        $boxId = $scan->json('unit_id');
        $this->assertSame('علبة', collect($scan->json('data.units'))->firstWhere('id', $boxId)['name']);
        $this->getJson('/api/v1/products/barcode/0000000?register_id='.$register->id, $auth)->assertNotFound();

        $created = $this->postJson('/api/v1/invoice-requests', [
            'cash_register_id' => $register->id, 'notes' => 'العميل ينتظر عند الكاشير',
            'items' => [['product_id' => $cable->id, 'unit_id' => $boxId, 'quantity' => 1], ['product_id' => $cable->id, 'quantity' => 2]],
        ], $auth)->assertCreated()->json('data');
        $this->assertSame('pending', $created['status']);
        $this->assertSame('علبة', $created['items'][0]['unit']);
        $expected = $found['units'][0]['price'] + 2 * $found['price'];
        $this->assertEqualsWithDelta($expected, $created['estimated_total'], 0.01);

        // الكاشير يحصّل الطلب من شاشة البيع
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($cashier)->postJson(route('invoice-requests.accept', $created['key']), ['payments' => [['method' => 'cash', 'amount' => 1000]]])->assertCreated();
        $this->app['auth']->forgetGuards();

        $shown = $this->getJson('/api/v1/invoice-requests/'.$created['key'], $auth)->assertOk()->json('data');
        $this->assertSame('accepted', $shown['status']);
        $this->assertNotNull($shown['invoice']['number']);
        $this->assertStringContainsString('/i/', $shown['invoice']['public_url']);
        $this->assertCount(1, $this->getJson('/api/v1/invoice-requests?status=accepted', $auth)->json('data'));
    }

    public function test_request_validation_register_scope_unit_and_cancel(): void
    {
        $token = $this->login();
        $auth = ['Authorization' => 'Bearer '.$token];
        $p = Product::where('name', 'like', 'شاحن%')->first();
        $cable = Product::with('units')->where('name', 'كيبل USB-C')->first();
        $register = CashRegister::whereIn('branch_id', User::where('email', 'employee@sabeel.test')->first()->branchIds())->first();

        $this->postJson('/api/v1/invoice-requests', ['cash_register_id' => 999999, 'items' => [['product_id' => $p->id, 'quantity' => 1]]], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('cash_register_id');
        $this->postJson('/api/v1/invoice-requests', ['cash_register_id' => $register->id, 'items' => [['product_id' => $p->id, 'unit_id' => $cable->units[0]->id, 'quantity' => 1]]], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('items');

        $id = $this->postJson('/api/v1/invoice-requests', ['cash_register_id' => $register->id, 'items' => [['product_id' => $p->id, 'quantity' => 1, 'discount' => 50]]], $auth)
            ->assertCreated()->json('data.id');
        $this->assertSame(0.0, (float) InvoiceRequest::find($id)->items[0]['discount']); // الموظف بدون صلاحية خصم
        $this->postJson('/api/v1/invoice-requests/'.InvoiceRequest::find($id)->public_id.'/cancel', [], $auth)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson('/api/v1/invoice-requests/'.InvoiceRequest::find($id)->public_id.'/cancel', [], $auth)->assertStatus(422);
    }

    public function test_logout_revokes_the_token_and_relogin_on_same_device_replaces_it(): void
    {
        $first = $this->login();
        $second = $this->login();
        $user = User::where('email', 'employee@sabeel.test')->first();
        $this->assertSame(1, $user->tokens()->count());
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => 'Bearer '.$second])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame($first, $second);
    }

    public function test_cashier_creates_a_quote_from_the_app_and_the_customer_accepts_it(): void
    {
        $token = $this->login('cashier@sabeel.test', 'Cashier@123');
        $auth = ['Authorization' => 'Bearer '.$token];
        $register = \App\Models\CashRegister::whereIn('branch_id', User::where('email', 'cashier@sabeel.test')->first()->branchIds())->first();
        $product = \App\Models\Product::where('type', 'stock')->where('is_active', true)->first();

        $res = $this->postJson('/api/v1/quotations', ['cash_register_id' => $register->id, 'buyer_name' => 'زائر المعرض', 'buyer_phone' => '0501112233',
            'items' => [['product_id' => $product->id, 'quantity' => 2]]], $auth)->assertCreated()
            ->assertJsonPath('data.status', 'sent')->assertJsonPath('data.customer.name', 'زائر المعرض');
        $this->assertStringContainsString('wa.me/966501112233', $res->json('data.whatsapp_url'));
        $id = $res->json('data.id');
        $this->getJson('/api/v1/quotations', $auth)->assertOk()->assertJsonPath('data.0.id', $id);

        $token40 = \App\Models\Quotation::find($id)->public_token;
        $this->post(route('quotations.public.respond', $token40), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/quotations/'.$res->json('data.key'), $auth)->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.accepted_via', 'link');

        // موظف الصالة بدون صلاحية العروض
        $employee = $this->login();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/quotations', [], ['Authorization' => 'Bearer '.$employee])->assertForbidden();
    }

    public function test_catalog_groups_variants_and_lists_them_with_options_stock_and_price(): void
    {
        $auth = ['Authorization' => 'Bearer '.$this->login()];
        $register = CashRegister::whereHas('openSession')->first();
        $shoe = \App\Models\Product::withoutGlobalScope('templates')->where('sku', 'SHOE')->firstOrFail();

        // بدون تجميع: 15 متغير، ومع التجميع: كرت واحد بملخص المجموعة
        $flat = collect($this->getJson('/api/v1/products?per_page=100&register_id='.$register->id, $auth)->assertOk()->json('data'))->where('parent_id', $shoe->id);
        $this->assertCount(15, $flat);
        $grouped = collect($this->getJson('/api/v1/products?grouped=1&per_page=100&register_id='.$register->id, $auth)->assertOk()->json('data'))->where('parent_id', $shoe->id);
        $this->assertCount(1, $grouped);
        $group = $grouped->first()['group'];
        $this->assertSame(['parent_id' => $shoe->id, 'name' => 'حذاء رياضي', 'count' => 15], array_intersect_key($group, array_flip(['parent_id', 'name', 'count'])));
        $this->assertEqualsWithDelta(239, $group['price_min'], 0.001);
        $this->assertEqualsWithDelta(259, $group['price_max'], 0.001);
        $this->assertEqualsWithDelta($flat->sum('stock'), $group['stock'], 0.001);
        // البحث يرجّع المتغيرات نفسها حتى مع التجميع
        $this->assertCount(15, collect($this->getJson('/api/v1/products?grouped=1&per_page=100&q='.urlencode('حذاء').'&register_id='.$register->id, $auth)->json('data')));

        $res = $this->getJson('/api/v1/products/'.$shoe->public_id.'/variants?register_id='.$register->id, $auth)->assertOk();
        $this->assertSame(['اللون', 'المقاس'], array_column($res->json('parent.options'), 'name'));
        $v44 = collect($res->json('data'))->first(fn ($v) => $v['variant']['المقاس'] === '44');
        $this->assertEqualsWithDelta(259, $v44['price'], 0.001);
        $this->getJson('/api/v1/products/999999/variants?register_id='.$register->id, $auth)->assertNotFound();

        // العملاء يرجعون برصيد النقاط
        $this->assertArrayHasKey('loyalty_points', $this->getJson('/api/v1/customers', $auth)->assertOk()->json('data.0'));
    }
}
