<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletPass;
use App\Support\BranchBrand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** هوية الفروع (TAS-2971): منحة المنصة وسجلها، وحفظ هوية الفرع، وظهورها في الفاتورة وشاشة العميل والمنيو والمتجر وبطاقة العميل، وأدوات المساعد */
class BranchBrandTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->branch = $this->register->branch;
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function grant(bool $on = true): void
    {
        $this->actingAs($this->admin(), 'platform')->post(route('admin.stores.branch-brands', $this->owner->establishment), ['on' => $on ? 1 : 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->owner = $this->owner->fresh(); // المنشأة المحمّلة على المستخدم تُقرأ من جديد كما في أي طلب حقيقي
    }

    private function brand(array $over = [], bool $withLogo = true)
    {
        return $this->actingAs($this->owner)->put(route('branches.brand', $this->branch), $over + [
            'brand_on' => 1, 'brand_name' => 'قهوة الشمال', 'brand_name_en' => 'North Coffee', 'brand_color' => '#0F766E',
        ] + ($withLogo ? ['logo' => UploadedFile::fake()->image('north.png', 240, 120), 'logo_dark' => UploadedFile::fake()->image('north-dark.png', 300, 90)] : []));
    }

    private function sale(): Invoice
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertSuccessful();

        return Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
    }

    public function test_the_option_is_hidden_until_the_platform_grants_it_and_the_grant_is_logged(): void
    {
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->assertDontSee('dlg-branch-brand');
        $this->actingAs($this->owner)->withHeader('X-Peek', '1')->get(route('branches.show', $this->branch))->assertOk()->assertDontSee('data-bpanel="brand"', false);
        $this->brand()->assertNotFound();

        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $this->owner->establishment))->assertOk()->assertSee('تفعيل هوية الفروع');
        $this->grant();
        $est = $this->owner->establishment->fresh();
        $this->assertTrue(BranchBrand::enabled($est));
        $this->assertSame($this->admin()->name, $est->branch_brands['log'][0]['by']);
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('إلغاء هوية الفروع')->assertSee('فعّلها');

        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->assertSee('dlg-branch-brand');
        $this->actingAs($this->owner)->withHeader('X-Peek', '1')->get(route('branches.show', $this->branch))->assertOk()->assertSee('data-bpanel="brand"', false)->assertSee('يتبع الفرع هوية المنشأة.');
    }

    public function test_merchant_saves_the_branch_identity_and_withdrawing_the_grant_returns_to_the_establishment(): void
    {
        $this->grant();
        $this->brand(['brand_name' => '', 'brand_name_en' => ''], false)->assertSessionHasErrors('brand_name');
        $this->brand(['brand_color' => 'red'])->assertSessionHasErrors('brand_color');
        $this->brand()->assertRedirect()->assertSessionHasNoErrors();

        $b = BranchBrand::get($this->branch->fresh());
        $this->assertSame(['on' => true, 'name' => 'قهوة الشمال', 'name_en' => 'North Coffee', 'color' => '#0f766e'], array_intersect_key($b, array_flip(['on', 'name', 'name_en', 'color'])));
        Storage::disk('local')->assertExists([$b['logo'], $b['logo_dark']]);
        $branch = $this->branch->fresh();
        $this->assertSame('North Coffee', BranchBrand::name($branch, null, 'en'));
        $this->assertStringContainsString('--color-brand-600:#0f766e', (string) BranchBrand::css($branch));
        $this->actingAs($this->owner)->withHeader('X-Peek', '1')->get(route('branches.show', $branch))->assertOk()->assertSee('لهذا الفرع هوية خاصة تظهر لعملائه.')->assertSee('#0f766e');

        // استبدال الشعار يحذف القديم، والحذف يعيد شعار المنشأة
        $old = $b['logo'];
        $this->brand()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $this->brand(['remove_logo_dark' => 1], false)->assertSessionHasNoErrors();
        $this->assertNull(BranchBrand::get($this->branch->fresh())['logo_dark']);

        // سحب المنحة: الفرع يتبع المنشأة وتبقى بياناته محفوظة
        $this->grant(false);
        $branch = $this->branch->fresh();
        $this->assertFalse(BranchBrand::active($branch));
        $this->assertSame($this->owner->establishment->fresh()->displayBrand('ar'), BranchBrand::name($branch, null, 'ar'));
        $this->assertSame('قهوة الشمال', BranchBrand::get($branch)['name']);
        $this->brand()->assertNotFound();
    }

    public function test_invoice_and_customer_screen_show_the_branch_brand_and_keep_the_legal_name_and_vat(): void
    {
        $est = $this->owner->establishment;
        $invoice = $this->sale();
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertDontSee('قهوة الشمال');

        $this->grant();
        $this->brand()->assertSessionHasNoErrors();
        $branchLogo = \App\Support\InvoiceTerms::logoUri(BranchBrand::get($this->branch->fresh())['logo']);
        foreach (['a4', 'thermal'] as $format) {
            $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()
                ->assertSee('قهوة الشمال')->assertSee($est->name)->assertSee($est->vat_number)->assertSee($branchLogo, false);
        }

        $this->actingAs($this->owner)->get(route('pos.display', ['register' => $this->register->id]))->assertOk()
            ->assertSee('قهوة الشمال')->assertSee('id="branch-brand"', false)->assertSee('b='.$this->branch->public_id, false)->assertSee('dark=1', false);

        // الرابط العام للشعار: ?b= يعيد شعار الفرع، وفرع غريب يعيد شعار المنشأة أو 404
        $png = Storage::disk('local')->get(BranchBrand::get($this->branch->fresh())['logo']);
        auth()->logout();
        $this->assertSame($png, $this->get(route('brand.logo', ['establishment' => $est->public_id, 'b' => $this->branch->public_id]))->assertOk()->getContent());
        $this->assertNotSame($png, (string) $this->get(route('brand.logo', ['establishment' => $est->public_id, 'b' => $this->branch->public_id, 'dark' => 1]))->getContent());
    }

    public function test_branch_menu_uses_the_branch_name_logo_and_color(): void
    {
        $this->signupStore([
            'store_name' => 'مطعم الهوية', 'owner_name' => 'سالم', 'email' => 'brand@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        $this->owner = User::where('email', 'brand@food.test')->first();
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $menu = fn () => $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token));
        $menu()->assertOk()->assertDontSee('id="branch-brand"', false);

        $this->grant();
        $this->brand()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(BranchBrand::active($this->branch->fresh()));
        auth()->logout();
        $menu()->assertOk()->assertSee('<title>North Coffee', false)->assertSee('id="branch-brand"', false);
        $logo = $this->get(route('branch.menu.logo', ['token' => $this->branch->fresh()->menu_token]))->assertOk();
        $this->assertSame('image/png', $logo->headers->get('Content-Type'));
    }

    public function test_customer_card_can_carry_a_branch_identity(): void
    {
        $party = Party::where(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true])->orderBy('id')->firstOrFail();
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->assertDontSee('هوية البطاقة');
        $this->grant();
        $this->brand()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->assertSee('هوية البطاقة')->assertSee('قهوة الشمال');

        $this->actingAs($this->owner)->put(route('loyalty.card.update'), ['template' => 'brand', 'strip' => 'pattern', 'branch' => $this->branch->id])->assertSessionHasNoErrors();
        $this->assertSame($this->branch->id, \App\Wallet\CardDesign::for($this->owner->establishment->fresh())['branch']);
        $pass = WalletPass::for($party->fresh());
        $this->assertSame('قهوة الشمال', $pass->content()['store']);
        $this->assertSame(BranchBrand::get($this->branch->fresh())['logo'], $pass->logoPath());

        // سحب المنحة يعيد البطاقة إلى هوية المنشأة
        $this->grant(false);
        $pass = WalletPass::for($party->fresh());
        $this->assertNotSame('قهوة الشمال', $pass->content()['store']);
        $this->assertNull($pass->logoPath());
    }

    public function test_assistant_reads_and_edits_the_branch_identity_only_when_granted(): void
    {
        $token = $this->connect(['store.read', 'store.design']);
        $r = $this->tool($token, 'update_branch_brand', ['branch' => $this->branch->public_id, 'name' => 'x']);
        $this->assertTrue((bool) $r['error']);
        $this->assertStringContainsString('غير مفعّلة', $r['raw']);

        $this->grant();
        $data = $this->ok($token, 'get_branch_brand');
        $this->assertTrue($data['enabled']);
        $this->assertContains($this->branch->public_id, array_column($data['branches'], 'id'));

        $dry = $this->ok($token, 'update_branch_brand', ['branch' => $this->branch->public_id, 'on' => true, 'name' => 'فرع النخبة', 'color' => '#112233', 'dry_run' => true]);
        $this->assertSame('فرع النخبة', $dry['shown_as']['ar']);
        $this->assertNull($this->branch->fresh()->brand);

        $this->ok($token, 'update_branch_brand', ['branch' => $this->branch->public_id, 'on' => true, 'name' => 'فرع النخبة', 'name_en' => 'Elite', 'color' => '#112233']);
        $this->assertSame('Elite', BranchBrand::name($this->branch->fresh(), null, 'en'));
        $this->assertTrue((bool) $this->tool($token, 'update_branch_brand', ['branch' => $this->branch->public_id, 'color' => 'blue'])['error']);
    }

    private function connect(array $scopes): string
    {
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true), 'raw' => $res->json('result.content.0.text')];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse((bool) $r['error'], $r['raw'] ?? '');

        return $r['data'];
    }
}
